#!/usr/bin/env bash
set -euo pipefail

# Prepare the template test database and clone per-worker PostgreSQL databases
# for ParaTest, then warm up the Symfony test cache.

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
project_root="$(cd "${script_dir}/.." && pwd)"
cd "${project_root}"

export XDEBUG_MODE=off
unset TEST_TOKEN

detect_default_processes() {
    local cpu_count=1
    if command -v nproc >/dev/null 2>&1; then
        cpu_count="$(nproc)"
    fi

    if [[ ! "${cpu_count}" =~ ^[1-9][0-9]*$ ]]; then
        cpu_count=1
    fi

    if (( 10#${cpu_count} > 4 )); then
        printf '4\n'
    else
        printf '%d\n' "$((10#${cpu_count}))"
    fi
}

usage() {
    printf 'Usage: %s [--processes=<1..32>] [--skip-migrate] [--no-warmup]\n' "$0" >&2
}

processes=""
processes_provided=0
skip_migrate=0
no_warmup=0

while [[ $# -gt 0 ]]; do
    case "$1" in
        --processes=*)
            processes="${1#--processes=}"
            processes_provided=1
            shift
            ;;
        --processes)
            if [[ $# -lt 2 ]]; then
                printf 'Error: --processes requires an integer value between 1 and 32.\n' >&2
                usage
                exit 1
            fi
            processes="$2"
            processes_provided=1
            shift 2
            ;;
        --skip-migrate)
            skip_migrate=1
            shift
            ;;
        --no-warmup)
            no_warmup=1
            shift
            ;;
        *)
            printf 'Error: unknown option "%s".\n' "$1" >&2
            usage
            exit 1
            ;;
    esac
done

if [[ "${processes_provided}" -eq 0 ]]; then
    if [[ -n "${PARATEST_PROCESSES:-}" ]]; then
        processes="${PARATEST_PROCESSES}"
    else
        processes="$(detect_default_processes)"
    fi
fi

if [[ ! "${processes}" =~ ^[1-9][0-9]?$ ]] || (( 10#${processes} < 1 || 10#${processes} > 32 )); then
    printf 'Error: invalid processes value "%s" (expected integer between 1 and 32).\n' "${processes}" >&2
    exit 1
fi

if [[ "${skip_migrate}" -eq 0 ]]; then
    php bin/console -e test doctrine:database:create --if-not-exists
    php bin/console -e test doctrine:migrations:migrate --no-interaction --allow-no-migration
fi

php scripts/clone-test-databases.php "${processes}"

if [[ "${no_warmup}" -eq 0 ]]; then
    php bin/console cache:warmup --env=test
fi
