#!/usr/bin/env bash
set -euo pipefail

# Detect which CI scopes are impacted by the current event and write boolean
# outputs (infra, docs, php, mutation, prod_build) to GITHUB_OUTPUT or stdout.

emit_outputs() {
    local infra="$1"
    local docs="$2"
    local php="$3"
    local mutation="$4"
    local prod_build="$5"

    if [[ -n "${GITHUB_OUTPUT:-}" ]]; then
        {
            printf 'infra=%s\n' "${infra}"
            printf 'docs=%s\n' "${docs}"
            printf 'php=%s\n' "${php}"
            printf 'mutation=%s\n' "${mutation}"
            printf 'prod_build=%s\n' "${prod_build}"
        } >> "${GITHUB_OUTPUT}"
    else
        printf 'infra=%s\n' "${infra}"
        printf 'docs=%s\n' "${docs}"
        printf 'php=%s\n' "${php}"
        printf 'mutation=%s\n' "${mutation}"
        printf 'prod_build=%s\n' "${prod_build}"
    fi
}

event_name="${EVENT_NAME:-}"
base_sha="${BASE_SHA:-}"
before_sha="${BEFORE_SHA:-}"
zero_sha="0000000000000000000000000000000000000000"

if [[ "${event_name}" == "workflow_dispatch" || "${event_name}" == "schedule" ]]; then
    emit_outputs "true" "true" "true" "true" "true"
    exit 0
fi

diff_base=""
if [[ "${event_name}" == "pull_request" ]]; then
    diff_base="${base_sha}"
else
    diff_base="${before_sha}"
fi

if [[ -z "${diff_base}" || "${diff_base}" == "${zero_sha}" || "${diff_base}" == -* || "${diff_base}" =~ [[:space:]] ]]; then
    emit_outputs "true" "true" "true" "true" "true"
    exit 0
fi

if ! git rev-parse --verify "${diff_base}^{commit}" >/dev/null 2>&1; then
    emit_outputs "true" "true" "true" "true" "true"
    exit 0
fi

changed_files=""
if ! changed_files="$(git -c core.quotepath=false diff --name-only "${diff_base}...HEAD")"; then
    emit_outputs "true" "true" "true" "true" "true"
    exit 0
fi

if [[ -z "${changed_files}" ]]; then
    emit_outputs "false" "false" "false" "false" "false"
    exit 0
fi

infra="false"
docs="false"
php="false"
mutation="false"
prod_build="false"

while IFS= read -r file; do
    [[ -z "${file}" ]] && continue

    case "${file}" in
        Dockerfile|compose*.yaml|frankenphp/*|bin/*.sh|.github/*|tests/ci/*)
            infra="true"
            ;;
    esac

    case "${file}" in
        docs/*|mkdocs.yml|.markdownlint-cli2.jsonc|README.md|AGENTS.md|PROJECT.md|CONTEXT.md|ISSUE.md)
            docs="true"
            ;;
    esac

    case "${file}" in
        src/*|tests/*|config/*|public/*|templates/*|composer.json|composer.lock|symfony.lock|phpunit*.xml*|phpstan*.neon*|.php-cs-fixer*.php|phparkitect.php|infection.json5|bin/console|bin/phpunit|bin/clone-test-databases.php|bin/prepare-test-databases.sh|bin/qa-lint.sh|bin/qa-static-ci.sh|Dockerfile|compose*.yaml|frankenphp/*)
            php="true"
            ;;
    esac

    case "${file}" in
        src/*|infection.json5|composer.lock)
            mutation="true"
            ;;
    esac

    case "${file}" in
        Dockerfile|compose.yaml|compose.prod.yaml|frankenphp/*|composer.json|composer.lock|symfony.lock|config/*)
            prod_build="true"
            ;;
    esac
done <<< "${changed_files}"

emit_outputs "${infra}" "${docs}" "${php}" "${mutation}" "${prod_build}"
