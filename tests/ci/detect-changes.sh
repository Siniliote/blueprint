#!/usr/bin/env bash
set -euo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
repo_root="$(cd "${script_dir}/../.." && pwd)"
detect_script="${repo_root}/.github/scripts/detect-changes.sh"

tmp_dir="$(mktemp -d)"
trap 'rm -rf "${tmp_dir}"' EXIT

init_repo() {
    local dir="$1"
    mkdir -p "${dir}"
    git -C "${dir}" init -q -b main
    git -C "${dir}" config user.name "CI Test"
    git -C "${dir}" config user.email "ci-test@example.com"
    mkdir -p "${dir}/docs" "${dir}/src" "${dir}/tests" "${dir}/config"
    printf 'init\n' > "${dir}/README.md"
    git -C "${dir}" add .
    git -C "${dir}" commit -q -m "chore: initial commit"
}

assert_outputs() {
    local label="$1"
    local actual="$2"
    local expected="$3"

    if [[ "${actual}" != "${expected}" ]]; then
        printf 'FAIL [%s]\nExpected:\n%s\nActual:\n%s\n' "${label}" "${expected}" "${actual}" >&2
        exit 1
    fi
    printf 'PASS [%s]\n' "${label}"
}

# 1. Docs-only PR
repo="${tmp_dir}/docs-only"
init_repo "${repo}"
base_sha="$(git -C "${repo}" rev-parse HEAD)"
printf '# Doc\n' > "${repo}/docs/guide.md"
git -C "${repo}" add docs/guide.md
git -C "${repo}" commit -q -m "docs: add guide"
actual="$(cd "${repo}" && EVENT_NAME=pull_request BASE_SHA="${base_sha}" "${detect_script}")"
assert_outputs "docs-only PR" "${actual}" $'infra=false\ndocs=true\nphp=false\nmutation=false\nprod_build=false'

# 2. PHP src PR
repo="${tmp_dir}/php-src"
init_repo "${repo}"
base_sha="$(git -C "${repo}" rev-parse HEAD)"
printf '<?php\n' > "${repo}/src/App.php"
git -C "${repo}" add src/App.php
git -C "${repo}" commit -q -m "feat: add app"
actual="$(cd "${repo}" && EVENT_NAME=pull_request BASE_SHA="${base_sha}" "${detect_script}")"
assert_outputs "php-src PR" "${actual}" $'infra=false\ndocs=false\nphp=true\nmutation=true\nprod_build=false'

# 3. Tests-only PR (runs PHP QA & tests, skips mutation & prod_build)
repo="${tmp_dir}/tests-only"
init_repo "${repo}"
base_sha="$(git -C "${repo}" rev-parse HEAD)"
printf '<?php\n' > "${repo}/tests/AppTest.php"
git -C "${repo}" add tests/AppTest.php
git -C "${repo}" commit -q -m "test: add app test"
actual="$(cd "${repo}" && EVENT_NAME=pull_request BASE_SHA="${base_sha}" "${detect_script}")"
assert_outputs "tests-only PR" "${actual}" $'infra=false\ndocs=false\nphp=true\nmutation=false\nprod_build=false'

# 4. Dockerfile PR (runs infra, php and prod_build)
repo="${tmp_dir}/dockerfile"
init_repo "${repo}"
base_sha="$(git -C "${repo}" rev-parse HEAD)"
printf 'FROM scratch\n' > "${repo}/Dockerfile"
git -C "${repo}" add Dockerfile
git -C "${repo}" commit -q -m "chore: add dockerfile"
actual="$(cd "${repo}" && EVENT_NAME=pull_request BASE_SHA="${base_sha}" "${detect_script}")"
assert_outputs "dockerfile PR" "${actual}" $'infra=true\ndocs=false\nphp=true\nmutation=false\nprod_build=true'

# 5. workflow_dispatch runs all scopes
actual="$(cd "${repo}" && EVENT_NAME=workflow_dispatch "${detect_script}")"
assert_outputs "workflow_dispatch" "${actual}" $'infra=true\ndocs=true\nphp=true\nmutation=true\nprod_build=true'

# 6. GITHUB_OUTPUT file support
out_file="${tmp_dir}/github_output"
(cd "${repo}" && EVENT_NAME=pull_request BASE_SHA="${base_sha}" GITHUB_OUTPUT="${out_file}" "${detect_script}")
actual="$(cat "${out_file}")"
assert_outputs "GITHUB_OUTPUT file" "${actual}" $'infra=true\ndocs=false\nphp=true\nmutation=false\nprod_build=true'
