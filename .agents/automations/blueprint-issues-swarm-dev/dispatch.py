#!/usr/bin/env python3
import argparse
import json
import subprocess
import sys
from pathlib import Path

REPO_OWNER = "sferey-pro"
REPO_NAME = "blueprint"
REPO_FULL = f"{REPO_OWNER}/{REPO_NAME}"
REPO_DIR = "/home/sferey/project/blueprint"
GH_BIN = "/home/sferey/.gemini/config/sidecars/gh-agent-gemini"
MODEL = "gemini-4-neon-high"
MAX_PER_RUN = 1
GH_TIMEOUT_S = 30
AGENTAPI_TIMEOUT_S = 60
STATE_DIR = Path("/home/sferey/.local/state/blueprint-automations")
STATE_FILE = STATE_DIR / "dev_state.json"

GRAPHQL_QUERY = """
query {
  repository(owner: "sferey-pro", name: "blueprint") {
    issues(first: 50, states: OPEN, orderBy: {field: CREATED_AT, direction: ASC}) {
      nodes {
        id
        number
        title
        url
        createdAt
        status { id name }
        labels(first: 10) { nodes { name } }
        parent { number title state }
        subIssues(first: 20) { nodes { number title state } }
        blockedBy(first: 20) { nodes { number title state } }
      }
    }
  }
}
"""


def run_gh(args: list[str]) -> str:
    res = subprocess.run(
        [GH_BIN, *args],
        capture_output=True,
        text=True,
        check=False,
        timeout=GH_TIMEOUT_S,
    )
    if res.returncode != 0:
        raise RuntimeError(f"gh {' '.join(args)} failed ({res.returncode}): {res.stderr.strip()}")
    return res.stdout


def fetch_open_issues() -> list[dict]:
    raw = run_gh(["api", "graphql", "-f", f"query={GRAPHQL_QUERY}"])
    payload = json.loads(raw)
    if payload.get("errors"):
        raise RuntimeError(f"GraphQL errors: {json.dumps(payload['errors'])}")
    return payload["data"]["repository"]["issues"]["nodes"]


def load_state() -> dict:
    if STATE_FILE.exists():
        try:
            data = json.loads(STATE_FILE.read_text(encoding="utf-8"))
            if isinstance(data, dict):
                data.setdefault("dispatched", [])
                return data
        except Exception as exc:
            print(f"[warn] Failed to load {STATE_FILE}: {exc}", file=sys.stderr)
    return {"dispatched": []}


def save_state(state: dict) -> None:
    STATE_DIR.mkdir(parents=True, exist_ok=True)
    tmp = STATE_FILE.with_suffix(".tmp")
    tmp.write_text(json.dumps(state, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    tmp.replace(STATE_FILE)


def build_dev_prompt(number: int, issue_node_id: str) -> str:
    return (
        f"/swarm Développe l'issue GitHub #{number} du dépôt {REPO_FULL} en suivant le plan validé en commentaire et les règles du dépôt (`{REPO_DIR}`), en français. "
        f"Utilise systématiquement `{GH_BIN}` (jamais `gh` directement) pour toutes les opérations GitHub afin d'agir sous l'identité `agent-gemini-sferey-pro[bot]`.\n\n"
        f"Étapes obligatoires :\n"
        f"1. Lis l'issue #{number} (`{GH_BIN} issue view {number} --repo {REPO_FULL} --json number,title,body,labels,url`) et tous ses commentaires (`{GH_BIN} api --paginate repos/{REPO_FULL}/issues/{number}/comments`), "
        f"en particulier le commentaire du plan (`<!-- blueprint-swarm-plan -->`). Si l'issue possède une issue parente (`parent`), lis-la aussi avec `{GH_BIN} issue view` pour le contexte global. "
        f"Lis également `AGENTS.md`, `PROJECT.md`, `CONTEXT.md` et `composer.json`.\n"
        f"2. Vérification de blocage humain : si une décision humaine manque, si une ambiguïté bloque l'implémentation ou si un ajout/modification de dépendance Composer est requis sans autorisation explicite dans l'issue ou ses commentaires, "
        f"n'improvise pas : publie clairement la question en commentaire sur l'issue (`{GH_BIN} issue comment {number} --repo {REPO_FULL} --body-file -`), "
        f"passe le label à `agent:blocked` (`{GH_BIN} issue edit {number} --repo {REPO_FULL} --add-label agent:blocked --remove-label agent:ready`) et arrête-toi.\n"
        f"3. Passe le statut GitHub de l'issue #{number} à `In progress` (`IS_kgAE`) via GraphQL : "
        f"`{GH_BIN} api graphql -f query='mutation {{ setIssueStatus(input: {{issueId: \"{issue_node_id}\", statusId: \"IS_kgAE\"}}) {{ issue {{ number status {{ name }} }} }} }}'`, "
        f"puis exécute le développement en mode `/swarm` :\n"
        f"   - Crée d'abord une nouvelle branche et un worktree isolé via `castor wt:create <branch>` avant toute écriture (ne modifie jamais `main` dans l'arbre principal).\n"
        f"   - Découpe les workers par vagues sans collision de fichiers, en référençant les skills `.agents/skills/symfony-*` (`symfony-developer`, `symfony-tests`, `symfony-docs`, `symfony-qa`, `symfony-reviewer`), un `verifier` en lecture seule, et la règle `.agents/rules/git-strategy.md` (commits atomiques Conventional Commits par worker, aucun squash lors de l'intégration).\n"
        f"   - Valide avec `castor qa:fast --no-fix` en itération rapide puis `castor qa` avant livraison.\n"
        f"4. Passe de revue de code obligatoire : après le développement et la QA, exécute au minimum une passe du skill `code-review` sur l'ensemble du diff, corrige tous les points relevés et re-valide la QA. "
        f"Si la revue révèle un point nécessitant une décision humaine, publie la question en commentaire sur l'issue et passe son label à `agent:blocked` (`{GH_BIN} issue edit {number} --repo {REPO_FULL} --add-label agent:blocked --remove-label agent:ready`).\n"
        f"5. Livraison PR (selon `PROJECT.md` et `.agents/rules/git-strategy.md`) : pousse la branche de travail (jamais sur `main`, jamais de force-push) en préservant l'historique des commits atomiques sans squash, et ouvre une draft Pull Request (`{GH_BIN} pr create --draft`) avec `Closes #{number}` dans la description (ou plusieurs PRs incrémentales / empilées si le volume dépasse ~800 à 1 000 lignes, avec `Closes #{number}` sur la dernière ; ne ferme jamais l'issue manuellement, ne la passe jamais à `Done` et ne merge jamais la PR).\n"
        f"6. Rapport de livraison HTML et publication en artifact `embedded_html` :\n"
        f"   - Lis et applique strictement le skill `symfony-delivery-report` (`.agents/skills/symfony-delivery-report/SKILL.md`).\n"
        f"   - Collecte les faits depuis l'issue (`{GH_BIN} issue view {number} --repo {REPO_FULL} --json number,title,body,comments,url`), la PR associée à la branche du worktree (`{GH_BIN} pr list --repo {REPO_FULL} --head <BRANCH> --state all --json number,title,url`), le contexte Git du worktree et les rapports QA locaux (`build/qa/report.json`, `build/qa/infection-summary.json`).\n"
        f"   - Génère `<WORKTREE_PATH>/build/reports/issue-{number}-report.html` conforme au skill (HTML5 + CSS inline uniquement, sans `<script>`, sans ressource externe, sans diff complet ni liste exhaustive des fichiers, avec liens vers la PR et son onglet `/files`).\n"
        f"   - Vérifie si un artifact `embedded_html` nommé `Rapport livraison issue {number}` existe déjà sur l'issue : `{GH_BIN} issue artifact list {number} --repo {REPO_FULL} --type embedded_html --json number,name,url`.\n"
        f"   - Publie le rapport de manière idempotente : s'il n'existe pas, `{GH_BIN} issue artifact create {number} --repo {REPO_FULL} --type embedded_html --name \"Rapport livraison issue {number}\" --body-file <WORKTREE_PATH>/build/reports/issue-{number}-report.html` ; s'il existe déjà (numéro `<ARTIFACT_NUMBER>`), `{GH_BIN} issue artifact edit {number} <ARTIFACT_NUMBER> --repo {REPO_FULL} --body-file <WORKTREE_PATH>/build/reports/issue-{number}-report.html`.\n"
        f"   - Ne modifie aucun fichier suivi par Git et récupère l'URL de l'artifact publié (via `{GH_BIN} issue artifact view {number} <ARTIFACT_NUMBER> --repo {REPO_FULL} --json url --jq .url`, ou `{GH_BIN} issue artifact list {number} --repo {REPO_FULL} --type embedded_html --json number,name,url` après création pour obtenir `<ARTIFACT_NUMBER>` et son URL).\n"
        f"7. Clôture de phase : passe le statut GitHub de l'issue #{number} à `In review` (`IS_kgAI`) via GraphQL : "
        f"`{GH_BIN} api graphql -f query='mutation {{ setIssueStatus(input: {{issueId: \"{issue_node_id}\", statusId: \"IS_kgAI\"}}) {{ issue {{ number status {{ name }} }} }} }}'`, "
        f"puis poste un bref commentaire récapitulatif sur l'issue #{number} avec le lien de la draft PR et l'URL de l'artifact publié."
    )


def trigger_conversation(prompt: str, dry_run: bool, label: str) -> None:
    if dry_run:
        print(f"[dry-run] Would launch agentapi new-conversation --model={MODEL} ({label})")
        return
    res = subprocess.run(
        ["agentapi", "new-conversation", f"--model={MODEL}", "--", prompt],
        capture_output=True,
        text=True,
        check=False,
        timeout=AGENTAPI_TIMEOUT_S,
    )
    if res.returncode != 0:
        raise RuntimeError(f"agentapi failed ({res.returncode}): {res.stderr.strip() or res.stdout.strip()}")
    print(f"[dispatched] {label}: {res.stdout.strip()}")


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--dry-run", action="store_true")
    args = parser.parse_args()

    issues = fetch_open_issues()

    state = load_state()
    open_ready_nums = {
        i["number"]
        for i in issues
        if "agent:ready" in [l["name"] for l in i["labels"]["nodes"]]
        and "agent:blocked" not in [l["name"] for l in i["labels"]["nodes"]]
    }
    state["dispatched"] = [n for n in state["dispatched"] if n in open_ready_nums]

    in_progress = [
        i["number"]
        for i in issues
        if ((i.get("status") or {}).get("name") or "") == "In progress"
        and any(l["name"].startswith("agent:") for l in i["labels"]["nodes"])
    ]
    if in_progress:
        print(f"[wait] Development already in progress on issue(s) {in_progress}; skipping dispatch")
        if not args.dry_run:
            save_state(state)
        print("[done] dispatched=0")
        return 0

    dispatched_count = 0

    for issue in issues:
        if dispatched_count >= MAX_PER_RUN:
            break

        num = issue["number"]
        title = issue["title"]
        status_name = (issue.get("status") or {}).get("name") or ""
        labels = {l["name"] for l in issue["labels"]["nodes"]}

        if status_name in {"Draft", "In review"}:
            print(f"[skip] #{num} ({title}): status is {status_name}")
            continue
        if "agent:ready" not in labels or "agent:blocked" in labels:
            continue

        open_blockers = [b["number"] for b in issue["blockedBy"]["nodes"] if b["state"] == "OPEN"]
        open_subs = [s["number"] for s in issue["subIssues"]["nodes"] if s["state"] == "OPEN"]
        if open_blockers or open_subs:
            print(f"[wait] #{num} ({title}): open blockers={open_blockers}, open subIssues={open_subs}")
            continue
        if num in state["dispatched"]:
            print(f"[skip] #{num} ({title}): dev already dispatched")
            continue

        trigger_conversation(build_dev_prompt(num, issue["id"]), args.dry_run, f"dev #{num}")
        if not args.dry_run:
            state["dispatched"].append(num)
            save_state(state)
        dispatched_count += 1

    if not args.dry_run:
        save_state(state)
    print(f"[done] dispatched={dispatched_count}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
