#!/usr/bin/env python3
import argparse
import json
import os
import subprocess
import sys
from pathlib import Path

REPO_OWNER = "sferey-pro"
REPO_NAME = "blueprint"
REPO_FULL = f"{REPO_OWNER}/{REPO_NAME}"
REPO_DIR = os.environ.get("BLUEPRINT_REPO_DIR", "/home/sferey/project/blueprint")
BOT_LOGIN = "agent-gemini-sferey-pro[bot]"
GH_BIN = os.environ.get(
    "GH_AGENT_GEMINI_BIN",
    "/home/sferey/.gemini/config/sidecars/gh-agent-gemini",
)
AGENTAPI_MODEL = "gemini-4-neon-high"
SKILL_REL_PATH = ".agents/skills/blueprint-issue-plan/SKILL.md"
MAX_PER_RUN = 3
GH_TIMEOUT_S = 30
AGENTAPI_TIMEOUT_S = 60
STATE_DIR = Path(
    os.environ.get("BLUEPRINT_STATE_DIR", "/home/sferey/.local/state/blueprint-automations")
)
STATE_FILE = STATE_DIR / "planner_state.json"

PLAN_MARKER = "<!-- blueprint-swarm-plan -->"
DECISIONS_MARKER = "<!-- blueprint-human-decisions -->"

GRAPHQL_OPEN_ISSUES_QUERY = """
query {
  repository(owner: "sferey-pro", name: "blueprint") {
    issues(first: 50, states: OPEN, orderBy: {field: CREATED_AT, direction: ASC}) {
      nodes {
        id
        number
        title
        state
        url
        createdAt
        status { id name }
        labels(first: 20) { nodes { name } }
        parent { number title state }
        subIssues(first: 20) { nodes { number title state } }
        blockedBy(first: 20) { nodes { number title state } }
      }
    }
  }
}
"""

GRAPHQL_SINGLE_ISSUE_QUERY = """
query($number: Int!) {
  repository(owner: "sferey-pro", name: "blueprint") {
    issue(number: $number) {
      id
      number
      title
      state
      url
      createdAt
      status { id name }
      labels(first: 20) { nodes { name } }
      parent { number title state }
      subIssues(first: 20) { nodes { number title state } }
      blockedBy(first: 20) { nodes { number title state } }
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
    raw = run_gh(["api", "graphql", "-f", f"query={GRAPHQL_OPEN_ISSUES_QUERY}"])
    payload = json.loads(raw)
    if payload.get("errors"):
        raise RuntimeError(f"GraphQL errors: {json.dumps(payload['errors'])}")
    return payload["data"]["repository"]["issues"]["nodes"]


def fetch_single_issue(number: int) -> dict | None:
    res = subprocess.run(
        [
            GH_BIN,
            "api",
            "graphql",
            "-F",
            f"number={number}",
            "-f",
            f"query={GRAPHQL_SINGLE_ISSUE_QUERY}",
        ],
        capture_output=True,
        text=True,
        check=False,
        timeout=GH_TIMEOUT_S,
    )
    payload = None
    if res.stdout.strip():
        try:
            payload = json.loads(res.stdout)
        except json.JSONDecodeError:
            payload = None

    if payload and payload.get("errors"):
        errors = payload["errors"]
        if all(e.get("type") == "NOT_FOUND" for e in errors):
            return None
        raise RuntimeError(f"GraphQL errors: {json.dumps(errors)}")

    if res.returncode != 0:
        raise RuntimeError(f"gh api graphql failed ({res.returncode}): {res.stderr.strip()}")
    if payload is None:
        raise RuntimeError("Empty GraphQL response")
    return payload["data"]["repository"]["issue"]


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


def build_analyze_prompt(number: int, mode: str = "autonome") -> str:
    skill_path = f"{REPO_DIR}/{SKILL_REL_PATH}"
    return (
        f"Lis et applique strictement le skill `blueprint-issue-plan` (`{skill_path}`) "
        f"pour l'issue GitHub #{number} du dépôt {REPO_FULL}.\n"
        f"- Dépôt local : `{REPO_DIR}`\n"
        f"- Sous-mode : `analyze`\n"
        f"- Mode d'exécution : `{mode}`\n"
        f"- Wrapper GitHub obligatoire (`GH_BIN`) : `{GH_BIN}` (ne jamais appeler `gh` directement, identité `{BOT_LOGIN}`)."
    )


def build_planned_update_prompt(
    number: int,
    plan_comment_id: int,
    decisions_comment_id: int | None,
    is_blocked: bool,
    mode: str = "autonome",
) -> str:
    skill_path = f"{REPO_DIR}/{SKILL_REL_PATH}"
    decisions_line = (
        f"- Commentaire décisions humaines existant (`{DECISIONS_MARKER}`) : ID `{decisions_comment_id}`"
        if decisions_comment_id is not None
        else f"- Commentaire décisions humaines existant (`{DECISIONS_MARKER}`) : aucun"
    )
    return (
        f"Lis et applique strictement le skill `blueprint-issue-plan` (`{skill_path}`) "
        f"pour l'issue GitHub #{number} du dépôt {REPO_FULL}.\n"
        f"- Dépôt local : `{REPO_DIR}`\n"
        f"- Sous-mode : `update-plan`\n"
        f"- Mode d'exécution : `{mode}`\n"
        f"- Commentaire de plan existant (`{PLAN_MARKER}`) : ID `{plan_comment_id}`\n"
        f"{decisions_line}\n"
        f"- Label `agent:blocked` présent : `{'oui' if is_blocked else 'non'}`\n"
        f"- Wrapper GitHub obligatoire (`GH_BIN`) : `{GH_BIN}` (ne jamais appeler `gh` directement, identité `{BOT_LOGIN}`)."
    )


def evaluate_issue(
    issue: dict,
    state: dict,
    mode: str,
    ignore_local_state: bool = False,
) -> tuple[dict | None, str, str]:
    num = issue["number"]
    title = issue["title"]
    issue_state = issue.get("state") or "OPEN"
    status_name = (issue.get("status") or {}).get("name") or ""
    labels = {l["name"] for l in issue["labels"]["nodes"]}

    if issue_state != "OPEN":
        return None, "skip", f"#{num} ({title}): state is {issue_state}"
    if status_name in {"Draft", "In progress", "In review"}:
        return None, "skip", f"#{num} ({title}): status is {status_name}"
    if not any(l.startswith("agent:") for l in labels):
        return None, "skip", f"#{num} ({title}): no agent:* label"
    if "agent:ready" in labels:
        return None, "skip", f"#{num} ({title}): label is agent:ready"
    if "agent:blocked" in labels and "agent:planned" not in labels:
        return None, "skip", f"#{num} ({title}): label is agent:blocked without agent:planned"

    if "agent:analyze" in labels:
        open_blockers = [b["number"] for b in issue["blockedBy"]["nodes"] if b["state"] == "OPEN"]
        open_subs = [s["number"] for s in issue["subIssues"]["nodes"] if s["state"] == "OPEN"]
        if open_blockers or open_subs:
            return (
                None,
                "wait",
                f"#{num} ({title}): open blockers={open_blockers}, open subIssues={open_subs}",
            )
        if not ignore_local_state and num in state["analyzed"]:
            return None, "skip", f"#{num} ({title}): analyze already dispatched"

        return (
            {
                "kind": "analyze",
                "number": num,
                "label": f"analyze #{num}",
                "prompt": build_analyze_prompt(num, mode=mode),
            },
            "dispatch",
            "",
        )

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
            return None, "skip", f"#{num} ({title}): agent:planned but no plan comment found"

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
            return None, "skip", f"#{num} ({title}): no newer human comments"

        latest_human = max(newer_human, key=lambda c: (c["updated_at"], c["id"]))
        comment_fingerprint = f"{latest_human['id']}:{latest_human['updated_at']}"
        if not ignore_local_state and state["reviewed_comments"].get(str(num)) == comment_fingerprint:
            return (
                None,
                "skip",
                f"#{num} ({title}): comment {comment_fingerprint} already reviewed",
            )

        return (
            {
                "kind": "update-plan",
                "number": num,
                "fingerprint": comment_fingerprint,
                "label": f"update-plan #{num} (comment {comment_fingerprint})",
                "prompt": build_planned_update_prompt(
                    num,
                    plan_id,
                    decisions_id,
                    "agent:blocked" in labels,
                    mode=mode,
                ),
            },
            "dispatch",
            "",
        )

    return (
        None,
        "skip",
        f"#{num} ({title}): no actionable planner label (expected agent:analyze or agent:planned)",
    )


def resolve_launcher(requested: str, targeted: bool) -> str:
    if requested != "auto":
        return requested
    return "agy" if targeted else "agentapi"


def resolve_mode(requested: str, launcher: str, print_mode: bool) -> str:
    if requested != "auto":
        return requested
    if launcher == "agy" and not print_mode:
        return "interactif"
    return "autonome"


def build_launcher_command(
    launcher: str,
    prompt: str,
    model: str | None,
    effort: str | None,
    print_mode: bool,
) -> list[str]:
    if launcher == "agentapi":
        resolved_model = model or AGENTAPI_MODEL
        return ["agentapi", "new-conversation", f"--model={resolved_model}", "--", prompt]

    cmd = ["agy"]
    if model:
        cmd.extend(["--model", model])
    if effort:
        cmd.extend(["--effort", effort])
    cmd.extend(["-p" if print_mode else "-i", prompt])
    return cmd


def trigger_conversation(
    prompt: str,
    dry_run: bool,
    label: str,
    launcher: str,
    model: str | None = None,
    effort: str | None = None,
    print_mode: bool = False,
) -> None:
    cmd = build_launcher_command(launcher, prompt, model, effort, print_mode)
    if dry_run:
        preview = " ".join(cmd[:-1])
        print(f"[dry-run] Would launch {preview} ({label})")
        return

    if launcher == "agentapi":
        res = subprocess.run(
            cmd,
            capture_output=True,
            text=True,
            check=False,
            timeout=AGENTAPI_TIMEOUT_S,
        )
        if res.returncode != 0:
            raise RuntimeError(
                f"agentapi failed ({res.returncode}): {res.stderr.strip() or res.stdout.strip()}"
            )
        print(f"[dispatched] {label}: {res.stdout.strip()}")
        return

    print(f"[launch] {label} via agy ({'print' if print_mode else 'interactive'})")
    res = subprocess.run(cmd, cwd=REPO_DIR, check=False)
    if res.returncode != 0:
        raise RuntimeError(f"agy failed ({res.returncode})")


def record_dispatch(state: dict, plan: dict) -> None:
    if plan["kind"] == "analyze":
        if plan["number"] not in state["analyzed"]:
            state["analyzed"].append(plan["number"])
    elif plan["kind"] == "update-plan":
        state["reviewed_comments"][str(plan["number"])] = plan["fingerprint"]


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Dispatch GitHub issue planning/update sessions for sferey-pro/blueprint."
    )
    parser.add_argument("--dry-run", action="store_true", help="Check guardrails without launching a session.")
    parser.add_argument(
        "--issue",
        type=int,
        default=None,
        help="Target a single GitHub issue number with strict guardrails enabled.",
    )
    parser.add_argument(
        "--ignore-local-state",
        action="store_true",
        help="Ignore local state deduplication (never bypasses GitHub guardrails).",
    )
    parser.add_argument(
        "--launcher",
        choices=["auto", "agentapi", "agy"],
        default="auto",
        help="Session launcher (default: agy with --issue, agentapi in scheduled mode).",
    )
    parser.add_argument(
        "--mode",
        choices=["auto", "autonome", "interactif"],
        default="auto",
        help="Execution mode passed to the skill.",
    )
    parser.add_argument(
        "--print",
        dest="print_mode",
        action="store_true",
        help="Run agy in non-interactive print mode (-p) instead of interactive mode (-i).",
    )
    parser.add_argument("--model", default=None, help="Override model identifier for the launcher.")
    parser.add_argument(
        "--effort",
        choices=["low", "medium", "high", "xhigh", "max"],
        default=None,
        help="Reasoning effort passed to agy.",
    )
    args = parser.parse_args(argv)
    if args.issue is not None and args.issue <= 0:
        parser.error("--issue must be a positive integer")
    return args


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)
    targeted = args.issue is not None
    launcher = resolve_launcher(args.launcher, targeted)
    mode = resolve_mode(args.mode, launcher, args.print_mode)
    state = load_state()

    if targeted:
        issue = fetch_single_issue(args.issue)
        if issue is None:
            print(f"[blocked] #{args.issue}: issue not found in {REPO_FULL}", file=sys.stderr)
            return 2

        plan, tag, reason = evaluate_issue(
            issue,
            state,
            mode=mode,
            ignore_local_state=args.ignore_local_state,
        )
        if plan is None:
            print(f"[blocked] {reason} ({tag})", file=sys.stderr)
            return 2

        trigger_conversation(
            plan["prompt"],
            args.dry_run,
            plan["label"],
            launcher=launcher,
            model=args.model,
            effort=args.effort,
            print_mode=args.print_mode,
        )
        if not args.dry_run:
            record_dispatch(state, plan)
            save_state(state)
        print("[done] dispatched=1")
        return 0

    issues = fetch_open_issues()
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

        plan, tag, reason = evaluate_issue(
            issue,
            state,
            mode=mode,
            ignore_local_state=args.ignore_local_state,
        )
        if plan is None:
            print(f"[{tag}] {reason}")
            continue

        trigger_conversation(
            plan["prompt"],
            args.dry_run,
            plan["label"],
            launcher=launcher,
            model=args.model,
            effort=args.effort,
            print_mode=args.print_mode,
        )
        if not args.dry_run:
            record_dispatch(state, plan)
            save_state(state)
        dispatched_count += 1

    if not args.dry_run:
        save_state(state)
    print(f"[done] dispatched={dispatched_count}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
