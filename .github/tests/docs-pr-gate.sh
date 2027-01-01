#!/usr/bin/env bash
set -euo pipefail

# Suite de tests pour .github/scripts/docs-pr-gate.sh dans un dépôt Git temporaire isolé.

script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
repo_root="$(cd -- "${script_dir}/../.." && pwd)"
gate_script="${repo_root}/.github/scripts/docs-pr-gate.sh"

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

printf 'base\n' > "${repo_dir}/init.txt"
git -C "${repo_dir}" add -- init.txt
git -C "${repo_dir}" commit -q --no-verify -m "chore: commit initial"
base_sha="$(git -C "${repo_dir}" rev-parse HEAD)"

passed=0
failed=0
change_seq=0

reset_repo() {
    git -C "${repo_dir}" reset --hard -q "${base_sha}"
    git -C "${repo_dir}" clean -fdq
}

commit_files() {
    local rel_path
    change_seq=$((change_seq + 1))

    for rel_path in "$@"; do
        mkdir -p "${repo_dir}/$(dirname -- "${rel_path}")"
        printf 'change-%d\n' "${change_seq}" > "${repo_dir}/${rel_path}"
    done

    git -C "${repo_dir}" add -- "$@"
    git -C "${repo_dir}" commit -q --no-verify -m "test: modification ${change_seq}"
}

assert_gate() {
    local name="$1"
    local expected="$2"
    local test_base_sha="$3"
    local test_pr_labels="$4"
    local test_pr_body="$5"

    local status=0
    local output=""
    if output="$(
        cd "${repo_dir}" &&
        BASE_SHA="${test_base_sha}" \
        PR_LABELS="${test_pr_labels}" \
        PR_BODY="${test_pr_body}" \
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

assert_canary_absent() {
    local name="$1"
    local canary_path="$2"

    if [[ ! -e "${canary_path}" ]]; then
        passed=$((passed + 1))
        printf 'PASS: %s\n' "${name}"
        return 0
    fi

    failed=$((failed + 1))
    printf 'FAIL: %s (le fichier canari a été créé : %s)\n' "${name}" "${canary_path}" >&2
    rm -f "${canary_path}"
    return 0
}

# 1. Modification dans src/ sans documentation ni justification -> échec
reset_repo
commit_files "api/src/App.php"
assert_gate "src/ sans doc ni justification" "fail" "${base_sha}" "[]" "Correction interne."

# 2. Modification dans config/ sans documentation ni justification -> échec
reset_repo
commit_files "api/config/services.yaml"
assert_gate "config/ sans doc ni justification" "fail" "${base_sha}" "[]" "Ajustement de service."

# 3. Modification dans src/ + docs/ (chemin standard et chemin avec accent Unicode) -> succès
reset_repo
commit_files "api/src/App.php" "docs/adr/0001-test.md"
assert_gate "src/ + docs/ standard" "pass" "${base_sha}" "[]" ""

reset_repo
commit_files "api/src/App.php" "docs/guide-déploiement.md"
assert_gate "src/ + docs/guide-déploiement.md (Unicode)" "pass" "${base_sha}" "[]" ""

# 4. Modification dans src/ + fichiers documentaires racine -> succès
for root_doc in "AGENTS.md" "README.md"; do
    reset_repo
    commit_files "api/src/App.php" "${root_doc}"
    assert_gate "src/ + ${root_doc}" "pass" "${base_sha}" "[]" ""
done

# 4b. Modification dans src/ + docs/CONTEXT.md ou docs/PROJECT.md -> succès
for gov_doc in "docs/CONTEXT.md" "docs/PROJECT.md"; do
    reset_repo
    commit_files "api/src/App.php" "${gov_doc}"
    assert_gate "src/ + ${gov_doc}" "pass" "${base_sha}" "[]" ""
done

# 5. Modification dans src/ + faux positifs documentaires -> échec
for fake_doc in "README.md.bak" "docs-fake.md"; do
    reset_repo
    commit_files "api/src/App.php" "${fake_doc}"
    assert_gate "src/ + faux positif ${fake_doc}" "fail" "${base_sha}" "[]" ""
done

# 6. Modification dans src/ + label no-doc-needed -> succès (et faux positif -> échec)
reset_repo
commit_files "api/src/App.php"
assert_gate "src/ + label no-doc-needed" "pass" "${base_sha}" '["enhancement","no-doc-needed"]' ""
assert_gate "src/ + label faux positif no-doc-needed-extra" "fail" "${base_sha}" '["no-doc-needed-extra"]' ""

# 7. Modification dans src/ + variantes valides de case cochée dans PR_BODY -> succès
reset_repo
commit_files "api/src/App.php"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_standard='- [x] `no-doc-needed` (motif : refactoring interne)'
assert_gate "src/ + case cochée standard" "pass" "${base_sha}" "[]" "${body_standard}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_upper_x='- [X] `no-doc-needed` (motif : correction technique)'
assert_gate "src/ + case cochée [X] majuscule" "pass" "${base_sha}" "[]" "${body_upper_x}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_asterisk='* [x] `no-doc-needed` (motif : nettoyage interne)'
assert_gate "src/ + case cochée puce astérisque" "pass" "${base_sha}" "[]" "${body_asterisk}"

body_no_backticks='- [x] no-doc-needed (motif : refactoring interne)'
assert_gate "src/ + case cochée sans backticks" "pass" "${base_sha}" "[]" "${body_no_backticks}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_crlf="$(printf 'Contexte\r\n- [x] `no-doc-needed` (motif : refactoring interne)\r\n')"
assert_gate "src/ + case cochée avec fin de ligne CRLF" "pass" "${base_sha}" "[]" "${body_crlf}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_dash_after_backtick='- [x] `no-doc-needed`- refactoring interne'
assert_gate "src/ + case cochée avec tiret collé au backtick fermant" "pass" "${base_sha}" "[]" "${body_dash_after_backtick}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_pr_template_filled='- [x] `no-doc-needed` : aucun changement de comportement, de contrat, d'\''invariant ou de configuration d'\''exploitation. Motif : refactoring interne sans impact de contrat.'
assert_gate "src/ + ligne 12 de PULL_REQUEST_TEMPLATE.md remplie" "pass" "${base_sha}" "[]" "${body_pr_template_filled}"

# 8. Modification dans src/ + case cochée avec _à préciser_ -> échec
# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_pr_template_placeholder='- [x] `no-doc-needed` : aucun changement de comportement, de contrat, d'\''invariant ou de configuration d'\''exploitation. Motif : _à préciser_.'
assert_gate "src/ + ligne 12 de PULL_REQUEST_TEMPLATE.md avec _à préciser_" "fail" "${base_sha}" "[]" "${body_pr_template_placeholder}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_placeholder_only='- [x] `no-doc-needed` (motif : _à préciser_)'
assert_gate "src/ + case cochée avec placeholder _à préciser_" "fail" "${base_sha}" "[]" "${body_placeholder_only}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_placeholder_mixed='- [x] `no-doc-needed` (motif : refactoring _à préciser_)'
assert_gate "src/ + case cochée avec texte et _à préciser_" "fail" "${base_sha}" "[]" "${body_placeholder_mixed}"

# 9. Modification dans src/ + case cochée sans motif réel, faux positif ou non cochée -> échec
# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_no_motif='- [x] `no-doc-needed`'
assert_gate "src/ + case cochée sans motif" "fail" "${base_sha}" "[]" "${body_no_motif}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_empty_motif='- [x] `no-doc-needed` (Motif :   )'
assert_gate "src/ + case cochée avec Motif vide" "fail" "${base_sha}" "[]" "${body_empty_motif}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_a_preciser_motif='- [x] `no-doc-needed` (motif : à préciser)'
assert_gate "src/ + case cochée avec motif à préciser" "fail" "${base_sha}" "[]" "${body_a_preciser_motif}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_a_preciser_bare='- [x] `no-doc-needed` (à préciser)'
assert_gate "src/ + case cochée avec à préciser seul" "fail" "${base_sha}" "[]" "${body_a_preciser_bare}"

body_false_positive_token='- [x] no-doc-needed-extra : refactoring interne'
assert_gate "src/ + faux positif no-doc-needed-extra sans backticks" "fail" "${base_sha}" "[]" "${body_false_positive_token}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
body_unchecked='- [ ] `no-doc-needed` (motif : refactoring interne)'
assert_gate "src/ + case non cochée" "fail" "${base_sha}" "[]" "${body_unchecked}"

# 10. Modification dans src/ + PR_BODY vide et PR_LABELS=[] -> échec
assert_gate "src/ + PR_BODY vide et PR_LABELS=[]" "fail" "${base_sha}" "[]" ""

# 11. Modification hors src/ et config/ uniquement -> succès
reset_repo
commit_files "api/tests/Unit/SampleTest.php"
assert_gate "hors src/ et config/ uniquement" "pass" "${base_sha}" "[]" ""

# 12. Validation fail-closed de BASE_SHA -> échec (sur commit hors src/ pour prouver le rejet précoce)
assert_gate "BASE_SHA vide" "fail" "" "[]" ""
assert_gate "BASE_SHA avec espace" "fail" "${base_sha} HEAD" "[]" ""
assert_gate "BASE_SHA commençant par tiret" "fail" "--all" "[]" ""
assert_gate "BASE_SHA inexistant" "fail" "deadbeefdeadbeefdeadbeefdeadbeefdeadbeef" "[]" ""

# 13. Validation fail-closed de PR_LABELS -> échec (sur commit hors src/ pour prouver le rejet précoce)
assert_gate "PR_LABELS vide" "fail" "${base_sha}" "" ""
assert_gate "PR_LABELS JSON invalide" "fail" "${base_sha}" "[invalide" ""
assert_gate "PR_LABELS objet JSON" "fail" "${base_sha}" '{"name":"no-doc-needed"}' ""
assert_gate "PR_LABELS tableau avec non-string" "fail" "${base_sha}" '["no-doc-needed", 42]' ""
assert_gate "PR_LABELS multi-documents JSON" "fail" "${base_sha}" '["no-doc-needed"] ["other"]' ""

# 14. Métacaractères shell dans PR_BODY -> aucune exécution et résultat attendu
reset_repo
commit_files "api/src/App.php"
canary_file="${tmp_dir}/canary"

# shellcheck disable=SC2016 # Chaîne littérale volontaire pour vérifier l'absence d'évaluation shell.
shell_meta_payload="$(printf 'test "$HOME" '\''quote'\'' $(touch %s) `touch %s`' "${canary_file}" "${canary_file}")"

assert_gate "PR_BODY métacaractères shell sans justification" "fail" "${base_sha}" "[]" "Contexte ${shell_meta_payload}"
assert_canary_absent "canari absent après PR_BODY invalide avec métacaractères" "${canary_file}"

# shellcheck disable=SC2016 # Backticks Markdown littéraux dans le corps de PR.
shell_meta_pass_body='- [x] `no-doc-needed` (motif : '"${shell_meta_payload}"')'
assert_gate "PR_BODY métacaractères shell avec case cochée valide" "pass" "${base_sha}" "[]" "${shell_meta_pass_body}"
assert_canary_absent "canari absent après PR_BODY valide avec métacaractères" "${canary_file}"

total=$((passed + failed))
printf '\nRésultat : %d/%d assertions réussies.\n' "${passed}" "${total}"

if [[ "${failed}" -ne 0 ]]; then
    exit 1
fi
