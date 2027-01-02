#!/usr/bin/env bash
set -euo pipefail

# Suite de tests pour .github/scripts/pr-governance-gate.sh dans un dépôt Git temporaire isolé.

script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
repo_root="$(cd -- "${script_dir}/../.." && pwd)"
gate_script="${repo_root}/.github/scripts/pr-governance-gate.sh"

if [[ ! -x "${gate_script}" ]]; then
    printf 'Erreur : script introuvable ou non exécutable : %s\n' "${gate_script}" >&2
    exit 1
fi

tmp_dir=""
# shellcheck disable=SC2329 # Invoked via EXIT trap.
cleanup() {
    if [[ -n "${tmp_dir}" && -d "${tmp_dir}" ]]; then
        rm -rf "${tmp_dir}"
    fi
}
trap cleanup EXIT

tmp_dir="$(mktemp -d)"
repo_dir="${tmp_dir}/repo"

git init -q "${repo_dir}"
git -C "${repo_dir}" config user.name "Test Runner"
git -C "${repo_dir}" config user.email "test@example.invalid"
git -C "${repo_dir}" config commit.gpgsign false
git -C "${repo_dir}" config core.hooksPath /dev/null

mkdir -p "${repo_dir}/api/src"
cat > "${repo_dir}/api/src/Existing.php" <<'EOF'
<?php
// @phpstan-ignore argument.type
$x = 1;
EOF
git -C "${repo_dir}" add -- api/src/Existing.php
git -C "${repo_dir}" commit -q --no-verify -m "chore: commit initial"
base_sha="$(git -C "${repo_dir}" rev-parse HEAD)"

passed=0
failed=0
change_seq=0

reset_repo() {
    git -C "${repo_dir}" reset --hard -q "${base_sha}"
    git -C "${repo_dir}" clean -fdq
}

commit_content() {
    local rel_path="$1"
    local content="$2"
    change_seq=$((change_seq + 1))

    mkdir -p "${repo_dir}/$(dirname -- "${rel_path}")"
    printf '%s\n' "${content}" > "${repo_dir}/${rel_path}"
    git -C "${repo_dir}" add -- "${rel_path}"
    git -C "${repo_dir}" commit -q --no-verify -m "test: modification ${change_seq}"
}

assert_gate() {
    local name="$1"
    local expected="$2"
    local test_base_sha="$3"
    local test_pr_labels="$4"
    local test_pr_author="$5"
    local test_max_lines="${6:-1500}"

    local status=0
    local output=""
    if output="$(
        cd "${repo_dir}" &&
        BASE_SHA="${test_base_sha}" \
        PR_LABELS="${test_pr_labels}" \
        PR_AUTHOR="${test_pr_author}" \
        MAX_DIFF_LINES="${test_max_lines}" \
        "${gate_script}" 2>&1
    )"; then
        status=0
    else
        status=$?
    fi

    if [[ "${expected}" == "pass" && "${status}" -eq 0 ]] || [[ "${expected}" == "fail" && "${status}" -ne 0 ]]; then
        passed=$((passed + 1))
        printf 'PASS: %s\n' "${name}"
        return 0
    fi

    failed=$((failed + 1))
    printf 'FAIL: %s (attendu=%s, exit=%d)\n' "${name}" "${expected}" "${status}" >&2
    printf '  Sortie : %s\n' "${output}" >&2
    return 0
}

# 1. Diff dans le budget
reset_repo
commit_content "api/src/Small.php" "<?php
final class Small {}"
assert_gate "diff sous le seuil" "pass" "${base_sha}" '[]' "sferey" "10"

# 2. Diff dépassant le seuil sans label
reset_repo
big_content="$(seq 1 15)"
commit_content "api/src/Big.php" "${big_content}"
assert_gate "diff au-dessus du seuil sans label" "fail" "${base_sha}" '[]' "sferey" "10"

# 3. Diff dépassant le seuil avec label large-pr-approved
assert_gate "diff au-dessus du seuil avec large-pr-approved" "pass" "${base_sha}" '["large-pr-approved"]' "sferey" "10"

# 4. Fichiers exclus du budget (composer.lock, package-lock.json et docs/)
reset_repo
commit_content "api/composer.lock" "${big_content}"
commit_content "web/package-lock.json" "${big_content}"
commit_content "docs/guide.md" "${big_content}"
assert_gate "fichiers exclus du budget de taille" "pass" "${base_sha}" '[]' "sferey" "10"

# 5. Nouveau @phpstan-ignore sans URL
reset_repo
commit_content "api/src/BadIgnore.php" "<?php
// @phpstan-ignore argument.type
\$a = 1;"
assert_gate "nouveau phpstan-ignore sans URL" "fail" "${base_sha}" '[]' "sferey" "100"

# 6. Nouveau @phpstan-ignore avec URL sur la même ligne
reset_repo
commit_content "api/src/GoodIgnoreSameLine.php" "<?php
// @phpstan-ignore argument.type (https://github.com/sferey-pro/blueprint/issues/42)
\$a = 1;"
assert_gate "nouveau phpstan-ignore avec URL meme ligne" "pass" "${base_sha}" '[]' "sferey" "100"

# 7. Nouveau @phpstan-ignore avec URL sur la ligne précédente
reset_repo
commit_content "api/src/GoodIgnorePrevLine.php" "<?php
// Voir https://github.com/sferey-pro/blueprint/issues/42
// @phpstan-ignore argument.type
\$a = 1;"
assert_gate "nouveau phpstan-ignore avec URL ligne precedente" "pass" "${base_sha}" '[]' "sferey" "100"

# 8. Suppression d'un @phpstan-ignore existant
reset_repo
commit_content "api/src/Existing.php" "<?php
\$x = 1;"
assert_gate "suppression d'un phpstan-ignore existant" "pass" "${base_sha}" '[]' "sferey" "100"

# 9. Bot modifiant un fichier de gouvernance sans label
reset_repo
commit_content "api/phpstan.dist.neon" "parameters:
    level: max"
assert_gate "bot modifie phpstan.dist.neon sans label" "fail" "${base_sha}" '[]' "agent-gemini-sferey-pro[bot]" "100"

# 10. Bot modifiant un fichier de gouvernance avec label governance-change-approved
assert_gate "bot modifie phpstan.dist.neon avec label" "pass" "${base_sha}" '["governance-change-approved"]' "agent-gemini-sferey-pro[bot]" "100"

# 11. Humain modifiant un fichier de gouvernance sans label
assert_gate "humain modifie phpstan.dist.neon sans label" "pass" "${base_sha}" '[]' "sferey" "100"

# 12. Entrées invalides (fail-closed)
assert_gate "BASE_SHA invalide" "fail" "--all" '[]' "sferey" "100"
assert_gate "PR_LABELS invalide" "fail" "${base_sha}" 'not-json' "sferey" "100"
assert_gate "MAX_DIFF_LINES invalide" "fail" "${base_sha}" '[]' "sferey" "0"

printf '\nRésumé : %d réussis, %d échoués.\n' "${passed}" "${failed}"
if (( failed > 0 )); then
    exit 1
fi
