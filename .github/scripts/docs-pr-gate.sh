#!/usr/bin/env bash
set -euo pipefail

# Enforce the Docs-as-Code PR gate: any change under src/ or config/ must be
# paired with a documentation update, the no-doc-needed label, or a checked
# no-doc-needed checkbox with a non-empty justification in the PR description.

fail() {
    local message="$1"
    printf '%s\n' "${message}" >&2
    exit 1
}

if ! command -v jq >/dev/null 2>&1; then
    fail "Erreur : jq est requis pour exécuter docs-pr-gate.sh."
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

pr_body="${PR_BODY:-}"

changed_files=""
if ! changed_files="$(git -c core.quotepath=false diff --name-only "${base_sha}...HEAD")"; then
    fail "Erreur : impossible de calculer les fichiers modifiés entre ${base_sha} et HEAD."
fi

if ! printf '%s\n' "${changed_files}" | grep -E '^(src|config)/' >/dev/null; then
    printf '%s\n' "Docs PR Gate validé : aucun fichier modifié dans src/ ou config/."
    exit 0
fi

if printf '%s\n' "${changed_files}" | grep -E '^docs/|^(CONTEXT|PROJECT|AGENTS|README)\.md$' >/dev/null; then
    printf '%s\n' "Docs PR Gate validé : mise à jour documentaire détectée."
    exit 0
fi

if printf '%s\n' "${pr_labels}" | jq -e 'any(. == "no-doc-needed")' >/dev/null; then
    printf '%s\n' "Docs PR Gate validé : label no-doc-needed présent."
    exit 0
fi

# shellcheck disable=SC2016 # Single-quoted jq program with jq variables.
valid_body_filter='
gsub("\r"; "")
| split("\n")
| any(
    (capture("^\\s*[-*]\\s*\\[[xX]\\]\\s+(?:`no-doc-needed`(?=$|[\\s:().,;/—–-])|no-doc-needed(?=$|[\\s:().,;/—–]))(?<rest>.*)$"; "i")? // null) as $match
    | $match != null
    and (
        $match.rest as $rest
        | ($rest | test("_\\s*à\\s+préciser_"; "i") | not)
        and (
            (
                if ($rest | test("(?:^|[^\\p{L}\\p{N}_])motif\\s*:"; "i")) then
                    ($rest | capture("(?:^|[^\\p{L}\\p{N}_])motif\\s*:(?<motif>.*)$"; "i") | .motif)
                else
                    $rest
                end
            ) as $motif
            | ($motif | test("[\\p{L}\\p{N}]"))
            and ($motif | test("^[\\s\\p{P}]*à\\s+préciser[\\s\\p{P}]*$"; "i") | not)
        )
    )
)
'

if printf '%s\n' "${pr_body}" | jq -Rse "${valid_body_filter}" >/dev/null; then
    printf '%s\n' "Docs PR Gate validé : case no-doc-needed cochée avec motif dans la description de la PR."
    exit 0
fi

# shellcheck disable=SC2016 # Single-quoted jq program containing backticks.
checked_box_filter='
gsub("\r"; "")
| split("\n")
| any(test("^\\s*[-*]\\s*\\[[xX]\\]\\s+(?:`no-doc-needed`(?=$|[\\s:().,;/—–-])|no-doc-needed(?=$|[\\s:().,;/—–]))"; "i"))
'

if printf '%s\n' "${pr_body}" | jq -Rse "${checked_box_filter}" >/dev/null; then
    printf '%s\n' "Erreur : la case no-doc-needed est cochée mais le motif est absent, vide ou contient encore _à préciser_." >&2
else
    printf '%s\n' "Erreur : des fichiers dans src/ ou config/ ont changé sans mise à jour documentaire ni justification no-doc-needed." >&2
fi

cat >&2 <<'EOF'
Options valides pour valider Docs PR Gate :
1. Mettre à jour la documentation (docs/, CONTEXT.md, PROJECT.md, AGENTS.md ou README.md).
2. Ajouter le label GitHub no-doc-needed à la Pull Request.
3. Cocher la case no-doc-needed dans la description de la Pull Request avec un motif réel non vide (sans le placeholder _à préciser_).
EOF

exit 1
