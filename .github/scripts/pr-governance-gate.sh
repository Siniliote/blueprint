#!/usr/bin/env bash
set -euo pipefail

# Enforce PR governance rules:
# 1. Diff size budget (<= MAX_DIFF_LINES non-generated lines, unless labeled large-pr-approved).
# 2. Every newly added @phpstan-ignore in PHP files must carry an https:// URL on the same or previous line.
# 3. Bot-authored PRs modifying governance files require the governance-change-approved label.

fail() {
    local message="$1"
    printf '%s\n' "${message}" >&2
    exit 1
}

if ! command -v jq >/dev/null 2>&1; then
    fail "Erreur : jq est requis pour exécuter pr-governance-gate.sh."
fi

base_sha="${BASE_SHA:-}"
if [[ -z "${base_sha}" || "${base_sha}" == -* || "${base_sha}" =~ [[:space:]] ]]; then
    fail "Erreur : BASE_SHA est requis et doit référencer un commit git valide."
fi

if ! git rev-parse --verify "${base_sha}^{commit}" >/dev/null 2>&1; then
    fail "Erreur : BASE_SHA ne correspond pas à un commit git valide (${base_sha})."
fi

pr_labels="${PR_LABELS:-}"
if [[ -z "${pr_labels}" ]]; then
    fail "Erreur : PR_LABELS est requis et doit être un tableau JSON de chaînes."
fi

if ! printf '%s\n' "${pr_labels}" | jq -es 'length == 1 and (.[0] | type == "array" and all(type == "string"))' >/dev/null 2>&1; then
    fail "Erreur : PR_LABELS doit être un tableau JSON valide de chaînes."
fi

max_diff_lines="${MAX_DIFF_LINES:-1500}"
if [[ ! "${max_diff_lines}" =~ ^[1-9][0-9]*$ ]]; then
    fail "Erreur : MAX_DIFF_LINES doit être un entier strictement positif (${max_diff_lines})."
fi

pr_author="${PR_AUTHOR:-}"

has_label() {
    local expected_label="$1"
    printf '%s\n' "${pr_labels}" | jq -e --arg expected "${expected_label}" 'any(. == $expected)' >/dev/null
}

is_excluded_from_size_budget() {
    local file_path="$1"
    case "${file_path}" in
        api/composer.lock|api/symfony.lock|web/package-lock.json|api/tests/Contract/pacts/*|docs/*|build/*)
            return 0
            ;;
        *)
            return 1
            ;;
    esac
}

is_governance_file() {
    local file_path="$1"
    case "${file_path}" in
        api/composer.json|api/composer.lock|api/phpstan.dist.neon|api/phparkitect.php|.agents/hooks/*|.github/scripts/pr-governance-gate.sh|.github/workflows/pr-governance-gate.yaml)
            return 0
            ;;
        *)
            return 1
            ;;
    esac
}

errors=0

# 1. Diff size budget
numstat_output=""
if ! numstat_output="$(git -c core.quotepath=false diff --numstat "${base_sha}...HEAD")"; then
    fail "Erreur : impossible de calculer les statistiques de diff entre ${base_sha} et HEAD."
fi

total_lines=0
while IFS=$'\t' read -r added deleted file_path; do
    [[ -z "${file_path}" ]] && continue
    if [[ "${added}" == "-" || "${deleted}" == "-" ]]; then
        continue
    fi
    if is_excluded_from_size_budget "${file_path}"; then
        continue
    fi
    total_lines=$((total_lines + added + deleted))
done <<< "${numstat_output}"

if (( total_lines > max_diff_lines )); then
    if has_label "large-pr-approved"; then
        printf 'PR Governance Gate : volume de %d lignes autorisé via le label large-pr-approved.\n' "${total_lines}"
    else
        printf 'Erreur : la Pull Request modifie %d lignes (seuil maximal : %d lignes hors lockfiles, pacts et docs/).\n' "${total_lines}" "${max_diff_lines}" >&2
        printf 'Découpez la PR en tranches empilées ou ajoutez le label GitHub large-pr-approved.\n' >&2
        errors=$((errors + 1))
    fi
fi

# 2. Newly added @phpstan-ignore without https:// URL on the same or previous line
php_diff=""
if ! php_diff="$(git -c core.quotepath=false diff -U1 "${base_sha}...HEAD" -- '*.php')"; then
    fail "Erreur : impossible de lire le diff PHP entre ${base_sha} et HEAD."
fi

current_file=""
prev_line=""
while IFS= read -r line; do
    if [[ "${line}" == "+++ b/"* ]]; then
        current_file="${line#+++ b/}"
        prev_line=""
        continue
    fi
    if [[ "${line}" == "@@ "* || "${line}" == "--- "* || "${line}" == "diff --git "* ]]; then
        prev_line=""
        continue
    fi

    if [[ "${line}" == "+"* ]]; then
        added_content="${line#+}"
        if [[ "${added_content}" == *"@phpstan-ignore"* ]]; then
            if [[ "${added_content}" != *"https://"* && "${prev_line}" != *"https://"* ]]; then
                printf 'Erreur : @phpstan-ignore ajouté sans lien https:// justificatif dans %s : %s\n' "${current_file}" "${added_content}" >&2
                errors=$((errors + 1))
            fi
        fi
        prev_line="${added_content}"
    elif [[ "${line}" == " "* ]]; then
        prev_line="${line# }"
    fi
done <<< "${php_diff}"

# 3. Governance files protection for bot PRs
if [[ "${pr_author}" == "agent-gemini-sferey-pro[bot]" ]]; then
    changed_files=""
    if ! changed_files="$(git -c core.quotepath=false diff --name-only "${base_sha}...HEAD")"; then
        fail "Erreur : impossible de lister les fichiers modifiés entre ${base_sha} et HEAD."
    fi

    touched_governance=()
    while IFS= read -r file_path; do
        [[ -z "${file_path}" ]] && continue
        if is_governance_file "${file_path}"; then
            touched_governance+=("${file_path}")
        fi
    done <<< "${changed_files}"

    if (( ${#touched_governance[@]} > 0 )); then
        if has_label "governance-change-approved"; then
            printf 'PR Governance Gate : modification de fichiers de gouvernance par %s autorisée via le label governance-change-approved.\n' "${pr_author}"
        else
            printf 'Erreur : la Pull Request ouverte par %s modifie des fichiers de gouvernance sans le label governance-change-approved :\n' "${pr_author}" >&2
            printf '  - %s\n' "${touched_governance[@]}" >&2
            errors=$((errors + 1))
        fi
    fi
fi

if (( errors > 0 )); then
    exit 1
fi

printf 'PR Governance Gate validé (%d lignes comptabilisées, seuil %d).\n' "${total_lines}" "${max_diff_lines}"
exit 0
