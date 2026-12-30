#!/usr/bin/env bash
set -uo pipefail

# Execute Symfony linters, OpenAPI JSON dump validation and Doctrine mapping
# validation sequentially without stopping on the first failure.

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
project_root="$(cd "${script_dir}/.." && pwd)"
cd "${project_root}" || exit 1

export XDEBUG_MODE=off

tmp_dir="$(mktemp -d)" || exit 1
active_child_pid=""

# shellcheck disable=SC2329 # Invoked via EXIT trap.
cleanup() {
    if [[ -n "${active_child_pid}" ]] && kill -0 "${active_child_pid}" 2>/dev/null; then
        kill -TERM "${active_child_pid}" 2>/dev/null || true
        wait "${active_child_pid}" 2>/dev/null || true
    fi
    if [[ -n "${tmp_dir}" ]]; then
        rm -rf "${tmp_dir}"
    fi
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

overall_exit=0
first_section=1

run_child() {
    "$@" <&0 &
    active_child_pid=$!
    wait "${active_child_pid}"
    local exit_code=$?
    active_child_pid=""
    return "${exit_code}"
}

append_with_newline() {
    local source_file="$1"
    local target_file="$2"

    if [[ -s "${source_file}" ]]; then
        cat "${source_file}" >> "${target_file}"
        if [[ "$(tail -c 1 "${source_file}" | wc -l)" -eq 0 ]]; then
            printf '\n' >> "${target_file}"
        fi
    fi
}

print_section() {
    local label="$1"
    local exit_code="$2"
    local output_file="$3"

    if [[ "${first_section}" -eq 0 ]]; then
        printf '\n'
    fi
    first_section=0

    printf '=== %s (exit %d) ===\n' "${label}" "${exit_code}"
    if [[ -s "${output_file}" ]]; then
        cat "${output_file}"
        if [[ "$(tail -c 1 "${output_file}" | wc -l)" -eq 0 ]]; then
            printf '\n'
        fi
    fi
}

run_check() {
    local label="$1"
    shift

    local output_file="${tmp_dir}/check.out"
    : > "${output_file}"

    run_child "$@" < /dev/null > "${output_file}" 2>&1
    local exit_code=$?

    if [[ "${exit_code}" -ne 0 ]]; then
        overall_exit=1
    fi

    print_section "${label}" "${exit_code}" "${output_file}"
}

run_openapi_check() {
    local label="openapi:dump"
    local stdout_file="${tmp_dir}/openapi.stdout"
    local stderr_file="${tmp_dir}/openapi.stderr"
    local validate_file="${tmp_dir}/openapi.validate"
    local output_file="${tmp_dir}/openapi.out"

    : > "${stdout_file}"
    : > "${stderr_file}"
    : > "${validate_file}"
    : > "${output_file}"

    run_child php bin/console nelmio:apidoc:dump --format=json < /dev/null > "${stdout_file}" 2> "${stderr_file}"
    local exit_code=$?

    if [[ "${exit_code}" -ne 0 ]]; then
        append_with_newline "${stderr_file}" "${output_file}"
        append_with_newline "${stdout_file}" "${output_file}"
        overall_exit=1
        print_section "${label}" "${exit_code}" "${output_file}"
        return
    fi

    run_child php -r '
        if (!is_object(json_decode(stream_get_contents(STDIN), false, 512, JSON_THROW_ON_ERROR))) {
            fwrite(STDERR, "Invalid OpenAPI JSON: expected a top-level JSON object.\n");
            exit(1);
        }
    ' < "${stdout_file}" > "${validate_file}" 2>&1
    exit_code=$?

    if [[ "${exit_code}" -ne 0 ]]; then
        append_with_newline "${stderr_file}" "${output_file}"
        append_with_newline "${validate_file}" "${output_file}"
        overall_exit=1
        print_section "${label}" "${exit_code}" "${output_file}"
        return
    fi

    printf 'OK\n' > "${output_file}"
    print_section "${label}" 0 "${output_file}"
}

run_check "lint:container" php bin/console lint:container
run_check "lint:yaml" php bin/console lint:yaml config/
run_check "lint:twig" php bin/console lint:twig templates/
run_openapi_check
run_check "doctrine:schema:validate" php bin/console doctrine:schema:validate --skip-sync

exit "${overall_exit}"
