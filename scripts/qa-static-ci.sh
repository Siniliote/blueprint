#!/usr/bin/env bash
set -uo pipefail

# Run static QA checks in parallel inside the PHP container, wait in a fixed
# order, print an ordered summary and group tool logs without interleaving.

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
project_root="$(cd "${script_dir}/.." && pwd)"
cd "${project_root}" || exit 1

export XDEBUG_MODE=off

tmp_dir="$(mktemp -d)" || exit 1
declare -a task_names=()
declare -a task_pids=()
declare -a task_exits=()
declare -a task_durations=()

# shellcheck disable=SC2329 # Invoked via cleanup (EXIT trap).
terminate_tasks() {
    local pid

    if [[ ${#task_pids[@]} -eq 0 ]]; then
        return
    fi

    for pid in "${task_pids[@]}"; do
        if [[ -n "${pid}" ]] && kill -0 "${pid}" 2>/dev/null; then
            kill -TERM "${pid}" 2>/dev/null || true
        fi
    done

    for pid in "${task_pids[@]}"; do
        if [[ -n "${pid}" ]]; then
            wait "${pid}" 2>/dev/null || true
        fi
    done
}

# shellcheck disable=SC2329 # Invoked via EXIT trap.
cleanup() {
    terminate_tasks
    if [[ -n "${tmp_dir}" ]]; then
        rm -rf "${tmp_dir}"
    fi
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

spawn_task() {
    local name="$1"
    shift

    local log_file="${tmp_dir}/${name}.log"
    local duration_file="${tmp_dir}/${name}.duration"

    (
        child_pid=""
        # shellcheck disable=SC2329 # Invoked via INT/TERM trap.
        terminate_child() {
            if [[ -n "${child_pid}" ]] && kill -0 "${child_pid}" 2>/dev/null; then
                kill -TERM "${child_pid}" 2>/dev/null || true
                wait "${child_pid}" 2>/dev/null || true
            fi
            exit 143
        }
        trap terminate_child INT TERM

        run_step() {
            "$@" &
            child_pid=$!
            wait "${child_pid}"
            local step_exit=$?
            child_pid=""
            return "${step_exit}"
        }

        SECONDS=0
        rc=0
        case "${name}" in
            composer)
                run_step composer validate --strict && run_step composer audit --locked
                rc=$?
                ;;
            *)
                run_step "$@"
                rc=$?
                ;;
        esac

        printf '%d\n' "${SECONDS}" > "${duration_file}"
        exit "${rc}"
    ) > "${log_file}" 2>&1 &

    task_names+=("${name}")
    task_pids+=("$!")
}

print_log_file() {
    local log_file="$1"

    if [[ -s "${log_file}" ]]; then
        cat "${log_file}"
        if [[ "$(tail -c 1 "${log_file}" | wc -l)" -eq 0 ]]; then
            printf '\n'
        fi
    fi
}

SECONDS=0

spawn_task "composer"
spawn_task "php-cs-fixer" vendor/bin/php-cs-fixer check --diff
spawn_task "phpstan" vendor/bin/phpstan analyse --no-progress --memory-limit=512M
spawn_task "phparkitect" vendor/bin/phparkitect check
spawn_task "linters" "${script_dir}/qa-lint.sh"

overall_exit=0
for i in "${!task_names[@]}"; do
    wait "${task_pids[i]}"
    exit_code=$?
    task_pids[i]=""
    task_exits[i]="${exit_code}"

    if [[ "${exit_code}" -ne 0 ]]; then
        overall_exit=1
    fi

    duration_file="${tmp_dir}/${task_names[i]}.duration"
    if [[ -f "${duration_file}" ]]; then
        task_durations[i]="$(cat "${duration_file}")"
    else
        task_durations[i]="?"
    fi
done

total_duration="${SECONDS}"

printf '=== Static QA Summary (total: %ds) ===\n' "${total_duration}"
for i in "${!task_names[@]}"; do
    status="PASS"
    if [[ "${task_exits[i]}" -ne 0 ]]; then
        status="FAIL"
    fi
    printf '  [%s] %s (%ss, exit %d)\n' \
        "${status}" \
        "${task_names[i]}" \
        "${task_durations[i]}" \
        "${task_exits[i]}"
done

is_gha=0
if [[ "${GITHUB_ACTIONS:-}" == "true" ]]; then
    is_gha=1
fi

for i in "${!task_names[@]}"; do
    name="${task_names[i]}"
    exit_code="${task_exits[i]}"
    duration="${task_durations[i]}"
    log_file="${tmp_dir}/${name}.log"

    printf '\n'
    if [[ "${exit_code}" -eq 0 ]]; then
        if [[ "${is_gha}" -eq 1 ]]; then
            printf '::group::[PASS] %s (%ss)\n' "${name}" "${duration}"
            print_log_file "${log_file}"
            printf '::endgroup::\n'
        else
            printf '=== [PASS] %s (%ss, exit 0) ===\n' "${name}" "${duration}"
            print_log_file "${log_file}"
        fi
    else
        if [[ "${is_gha}" -eq 1 ]]; then
            printf '::error title=Static QA failed (%s)::%s failed with exit code %d (%ss)\n' \
                "${name}" "${name}" "${exit_code}" "${duration}"
        fi
        printf '=== [FAIL] %s (%ss, exit %d) ===\n' "${name}" "${duration}" "${exit_code}"
        print_log_file "${log_file}"
    fi
done

exit "${overall_exit}"
