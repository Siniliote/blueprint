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
BOT_LOGIN = "agent-gemini-sferey-pro[bot]"
GH_BIN = "/home/sferey/.gemini/config/sidecars/gh-agent-gemini"
MODEL = "gemini-4-neon-high"
MAX_PER_RUN = 3
GH_TIMEOUT_S = 30
AGENTAPI_TIMEOUT_S = 60
STATE_DIR = Path("/home/sferey/.local/state/blueprint-automations")
STATE_FILE = STATE_DIR / "planner_state.json"

PLAN_MARKER = "<!-- blueprint-swarm-plan -->"
DECISIONS_MARKER = "<!-- blueprint-human-decisions -->"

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


def fetch_issue_comments(number: int) -> list[dict]:
    raw = run_gh(["api", "--paginate", "--slurp", f"repos/{REPO_FULL}/issues/{number}/comments"])
    pages = json.loads(raw)
    comments: list[dict] = []
    for page in pages:
        if isinstance(page, list):
            comments.extend(page)
    return comments


def load_state() -> dict:
    if STATE_FILE.exists():
        try:
            data = json.loads(STATE_FILE.read_text(encoding="utf-8"))
            if isinstance(data, dict):
                data.setdefault("analyzed", [])
                data.setdefault("reviewed_comments", {})
                return data
        except Exception as exc:
            print(f"[warn] Failed to load {STATE_FILE}: {exc}", file=sys.stderr)
    return {"analyzed": [], "reviewed_comments": {}}


def save_state(state: dict) -> None:
    STATE_DIR.mkdir(parents=True, exist_ok=True)
    tmp = STATE_FILE.with_suffix(".tmp")
    tmp.write_text(json.dumps(state, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    tmp.replace(STATE_FILE)


def build_analyze_prompt(number: int) -> str:
    return (
        f"Analyse l'issue GitHub #{number} du dépôt {REPO_FULL} par rapport au code actuel dans {REPO_DIR}, "
        f"rédige un plan d'implémentation avec /swarm en français, publie ce plan en commentaire sur l'issue et mets à jour les labels. "
        f"Utilise systématiquement `{GH_BIN}` (jamais `gh` directement) pour toutes les opérations GitHub afin d'agir sous l'identité `{BOT_LOGIN}`.\n\n"
        f"Étapes :\n"
        f"1. Lis l'issue #{number} et tous ses commentaires avec `{GH_BIN} issue view {number} --repo {REPO_FULL} --json number,title,body,labels,comments,url`. "
        f"Si l'issue a une issue parente (`parent`) ou des sous-issues/dépendances déjà fermées, lis-les aussi avec `{GH_BIN} issue view` pour respecter les frontières de périmètre et la cohérence globale.\n"
        f"2. Lis `PROJECT.md`, `CONTEXT.md` et `composer.json` dans `{REPO_DIR}`, puis inspecte les fichiers pertinents du code actuel (`src/`, `config/`, `tests/`, `docs/`).\n"
        f"3. Rédige une analyse factuelle comprenant : résumé du besoin, dépendances Composer éventuelles (soumises à validation humaine selon `AGENTS.md`), "
        f"analyse d'impact (Bounded Contexts, couches Domain/Application/Infrastructure/UserInterface, Doctrine, sécurité, RFC 9457, tests, documentation Docs-as-Code), "
        f"plan d'implémentation structuré et prompt `/swarm` prêt à l'emploi pour développer la fonctionnalité (branche/worktree via `castor wt:create <branch>`, découpage en workers par vagues sans collision de fichiers, "
        f"skills `symfony-*` associés, `verifier` en lecture seule avec checklist d'invariants numérotée et niveau QA, respect de `.agents/rules/git-strategy.md` : commits atomiques Conventional Commits par worker sans squash, et découpage en PRs empilées si le volume estimé dépasse ~800 à 1 000 lignes). "
        f"Le plan et le prompt `/swarm` doivent impérativement prévoir en fin de développement : "
        f"(a) au minimum une passe de `code-review` (skill `code-review`) suivie de la correction des points relevés, "
        f"(b) la génération du rapport HTML autonome (`build/reports/issue-{number}-report.html`) en appliquant le skill `symfony-delivery-report` (`.agents/skills/symfony-delivery-report/SKILL.md` : HTML5 + CSS inline uniquement, sans `<script>`, sans ressource externe, sans diff complet ni liste exhaustive des fichiers, avec liens vers la PR et `/files`) puis sa publication idempotente en artifact `embedded_html` (`Rapport livraison issue {number}`) sur l'issue GitHub, et "
        f"(c) si une validation ou décision humaine est nécessaire en cours de route, poser la question en commentaire sur l'issue GitHub et passer son label à `agent:blocked` (en utilisant `{GH_BIN}`).\n"
        f"4. Commence le commentaire du plan par la ligne `{PLAN_MARKER}` et publie-le sur l'issue #{number} avec `{GH_BIN} issue comment {number} --repo {REPO_FULL} --body-file -`.\n"
        f"5. Gestion des décisions humaines avant implémentation :\n"
        f"   - Si **aucune décision humaine** n'est requise : applique uniquement `agent:planned` (`{GH_BIN} issue edit {number} --repo {REPO_FULL} --add-label agent:planned --remove-label agent:analyze`).\n"
        f"   - Si **une ou plusieurs décisions humaines** sont requises avant implémentation (dépendance Composer à valider, choix métier/sécurité/API, ambiguïté) : publie un **second commentaire séparé**, court et numéroté (`1.`, `2.`, ...), commençant par la ligne `{DECISIONS_MARKER}`, listant uniquement les décisions attendues avec une option recommandée pour chacune et invitant à répondre en commentaire (ex. `1A, 2 OK`). Applique alors les deux labels `agent:planned` et `agent:blocked` (`{GH_BIN} issue edit {number} --repo {REPO_FULL} --add-label agent:planned,agent:blocked --remove-label agent:analyze`).\n"
        f"6. Ne modifie aucun fichier du dépôt local, ne ferme jamais l'issue et ne lance pas `/swarm`."
    )


def build_planned_update_prompt(
    number: int, plan_comment_id: int, decisions_comment_id: int | None, is_blocked: bool
) -> str:
    decisions_info = (
        f"Un commentaire de décisions humaines existe déjà (ID {decisions_comment_id}, marqueur `{DECISIONS_MARKER}`)."
        if decisions_comment_id is not None
        else f"Aucun commentaire `{DECISIONS_MARKER}` n'existe encore sur l'issue."
    )
    blocked_info = (
        "L'issue porte actuellement `agent:planned` et `agent:blocked`."
        if is_blocked
        else "L'issue porte actuellement `agent:planned`."
    )
    return (
        f"De nouveaux commentaires humains ont été postés sur l'issue GitHub #{number} du dépôt {REPO_FULL}. {blocked_info} {decisions_info}\n"
        f"Analyse ces commentaires par rapport au plan existant (commentaire ID {plan_comment_id}) et au code actuel dans {REPO_DIR}, et mets à jour le commentaire du plan (et des décisions humaines) si nécessaire. "
        f"Utilise systématiquement `{GH_BIN}` (jamais `gh` directement) pour toutes les opérations GitHub afin d'agir sous l'identité `{BOT_LOGIN}`.\n\n"
        f"Étapes :\n"
        f"1. Lis l'issue #{number} avec `{GH_BIN} issue view {number} --repo {REPO_FULL} --json number,title,body,labels,url` et tous les commentaires avec `{GH_BIN} api --paginate repos/{REPO_FULL}/issues/{number}/comments`.\n"
        f"2. Examine le commentaire du plan (ID {plan_comment_id}), l'éventuel commentaire `{DECISIONS_MARKER}` et les nouveaux commentaires humains ajoutés depuis. "
        f"Inspecte les fichiers pertinents de `{REPO_DIR}` (`PROJECT.md`, `CONTEXT.md`, `composer.json`, `src/`, `config/`, `tests/`, `docs/`) si besoin.\n"
        f"3. Mise à jour du plan et des décisions :\n"
        f"   - Si les commentaires humains apportent des réponses ou ajustements au plan : mets à jour directement le commentaire du plan ID {plan_comment_id} en conservant la première ligne `{PLAN_MARKER}`, "
        f"via `jq -n --arg body ... '{{body: $body}}' | {GH_BIN} api --method PATCH repos/{REPO_FULL}/issues/comments/{plan_comment_id} --input -`.\n"
        f"   - Si toutes les décisions humaines sont maintenant tranchées : mets à jour l'éventuel commentaire `{DECISIONS_MARKER}` (ID {decisions_comment_id}) via `PATCH` pour acter les choix retenus (en conservant `{DECISIONS_MARKER}` en première ligne), et retire `agent:blocked` s'il est présent (`{GH_BIN} issue edit {number} --repo {REPO_FULL} --remove-label agent:blocked`).\n"
        f"   - S'il reste des décisions humaines en suspens ou qu'une nouvelle ambiguïté bloquante apparaît : mets à jour le commentaire `{DECISIONS_MARKER}` (ou crée-le s'il n'existe pas, avec `{DECISIONS_MARKER}` en première ligne) en ne listant que les points restants, et assure-toi que `agent:blocked` est présent (`{GH_BIN} issue edit {number} --repo {REPO_FULL} --add-label agent:blocked`).\n"
        f"   - Si aucune modification du plan n'est nécessaire et qu'aucun blocage n'est en cours : ne touche pas au commentaire du plan et résume brièvement pourquoi dans cette conversation.\n"
        f"4. Ne modifie aucun fichier du dépôt local, ne ferme jamais l'issue et ne lance pas `/swarm`."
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
    open_analyze_nums = {
        i["number"]
        for i in issues
        if "agent:analyze" in [l["name"] for l in i["labels"]["nodes"]]
    }
    open_planned_keys = {
        str(i["number"])
        for i in issues
        if "agent:planned" in [l["name"] for l in i["labels"]["nodes"]]
    }
    state["analyzed"] = [n for n in state["analyzed"] if n in open_analyze_nums]
    state["reviewed_comments"] = {
        k: v for k, v in state["reviewed_comments"].items() if k in open_planned_keys
    }

    dispatched_count = 0

    for issue in issues:
        if dispatched_count >= MAX_PER_RUN:
            break

        num = issue["number"]
        title = issue["title"]
        status_name = (issue.get("status") or {}).get("name") or ""
        labels = {l["name"] for l in issue["labels"]["nodes"]}

        if status_name == "Draft":
            print(f"[skip] #{num} ({title}): status is Draft")
            continue
        if not any(l.startswith("agent:") for l in labels):
            print(f"[skip] #{num} ({title}): no agent:* label")
            continue
        if "agent:ready" in labels:
            print(f"[skip] #{num} ({title}): label is agent:ready")
            continue
        if "agent:blocked" in labels and "agent:planned" not in labels:
            print(f"[skip] #{num} ({title}): label is agent:blocked without agent:planned")
            continue

        if "agent:analyze" in labels:
            open_blockers = [b["number"] for b in issue["blockedBy"]["nodes"] if b["state"] == "OPEN"]
            open_subs = [s["number"] for s in issue["subIssues"]["nodes"] if s["state"] == "OPEN"]
            if open_blockers or open_subs:
                print(f"[wait] #{num} ({title}): open blockers={open_blockers}, open subIssues={open_subs}")
                continue
            if num in state["analyzed"]:
                print(f"[skip] #{num} ({title}): analyze already dispatched")
                continue

            trigger_conversation(build_analyze_prompt(num), args.dry_run, f"analyze #{num}")
            if not args.dry_run:
                state["analyzed"].append(num)
                save_state(state)
            dispatched_count += 1
            continue

        if "agent:planned" in labels:
            comments = fetch_issue_comments(num)

            plan_comment = next(
                (c for c in comments if PLAN_MARKER in (c.get("body") or "")),
                None,
            )
            if plan_comment is None:
                plan_comment = next(
                    (c for c in comments if "/swarm" in (c.get("body") or "")),
                    None,
                )
            if plan_comment is None:
                print(f"[skip] #{num} ({title}): agent:planned but no plan comment found")
                continue

            decisions_comment = next(
                (c for c in comments if DECISIONS_MARKER in (c.get("body") or "")),
                None,
            )

            plan_id = plan_comment["id"]
            decisions_id = decisions_comment["id"] if decisions_comment else None
            ref_updated_at = plan_comment["updated_at"]
            if decisions_comment and decisions_comment["updated_at"] > ref_updated_at:
                ref_updated_at = decisions_comment["updated_at"]

            newer_human = [
                c
                for c in comments
                if c["id"] not in {plan_id, decisions_id}
                and (c.get("user") or {}).get("login") != BOT_LOGIN
                and (c.get("user") or {}).get("type") != "Bot"
                and PLAN_MARKER not in (c.get("body") or "")
                and DECISIONS_MARKER not in (c.get("body") or "")
                and (c["updated_at"] > ref_updated_at or c["created_at"] > ref_updated_at)
            ]
            if not newer_human:
                print(f"[skip] #{num} ({title}): no newer human comments")
                continue

            latest_human = max(newer_human, key=lambda c: (c["updated_at"], c["id"]))
            comment_fingerprint = f"{latest_human['id']}:{latest_human['updated_at']}"
            if state["reviewed_comments"].get(str(num)) == comment_fingerprint:
                print(f"[skip] #{num} ({title}): comment {comment_fingerprint} already reviewed")
                continue

            trigger_conversation(
                build_planned_update_prompt(num, plan_id, decisions_id, "agent:blocked" in labels),
                args.dry_run,
                f"update-plan #{num} (comment {comment_fingerprint})",
            )
            if not args.dry_run:
                state["reviewed_comments"][str(num)] = comment_fingerprint
                save_state(state)
            dispatched_count += 1

    if not args.dry_run:
        save_state(state)
    print(f"[done] dispatched={dispatched_count}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
