#!/usr/bin/env python3
"""Antigravity PreToolUse hook enforcing worktree, guarded-file and phpstan-ignore rules."""

from __future__ import annotations

import json
import os
import re
import subprocess
import sys
from pathlib import Path
from typing import Any

GUARDED_REPO_FILES = frozenset(
    {
        "api/composer.json",
        "api/composer.lock",
        "api/phpstan.dist.neon",
        "api/phparkitect.php",
    }
)

PHPSTAN_IGNORE_RE = re.compile(r"@phpstan-ignore\b", re.IGNORECASE)
HTTPS_URL_RE = re.compile(r"https://\S+", re.IGNORECASE)


def _env_flag(name: str) -> bool:
    return os.environ.get(name, "").strip().lower() in {"1", "true", "yes"}


def _existing_ancestor(path: Path) -> Path | None:
    current = path if path.is_dir() else path.parent
    while True:
        if current.exists():
            return current
        parent = current.parent
        if parent == current:
            return None
        current = parent


def _git_context(target_path: Path) -> tuple[Path, str] | None:
    anchor = _existing_ancestor(target_path)
    if anchor is None:
        return None

    try:
        top = subprocess.run(
            ["git", "-C", str(anchor), "rev-parse", "--show-toplevel"],
            capture_output=True,
            text=True,
            timeout=2,
            check=False,
        )
        if top.returncode != 0 or not top.stdout.strip():
            return None

        branch = subprocess.run(
            ["git", "-C", str(anchor), "symbolic-ref", "--short", "HEAD"],
            capture_output=True,
            text=True,
            timeout=2,
            check=False,
        )
        if branch.returncode != 0 or not branch.stdout.strip():
            branch = subprocess.run(
                ["git", "-C", str(anchor), "rev-parse", "--abbrev-ref", "HEAD"],
                capture_output=True,
                text=True,
                timeout=2,
                check=False,
            )
            if branch.returncode != 0:
                return None

        return Path(top.stdout.strip()).resolve(), branch.stdout.strip()
    except (OSError, subprocess.SubprocessError):
        return None


def _collect_written_snippets(args: dict[str, Any]) -> list[str]:
    snippets: list[str] = []
    for key in ("Content", "content", "Replacement", "replacement"):
        val = args.get(key)
        if isinstance(val, str) and val:
            snippets.append(val)

    edits = args.get("Edits") or args.get("edits")
    if isinstance(edits, list):
        for edit in edits:
            if isinstance(edit, dict):
                rep = edit.get("Replacement") or edit.get("replacement")
                if isinstance(rep, str) and rep:
                    snippets.append(rep)

    return snippets


def _has_unjustified_phpstan_ignore(snippets: list[str]) -> bool:
    for snippet in snippets:
        lines = snippet.splitlines()
        for idx, line in enumerate(lines):
            if not PHPSTAN_IGNORE_RE.search(line):
                continue
            prev_line = lines[idx - 1] if idx > 0 else ""
            if not HTTPS_URL_RE.search(line) and not HTTPS_URL_RE.search(prev_line):
                return True
    return False


def evaluate_payload(payload: dict[str, Any]) -> dict[str, Any]:
    tool_call = payload.get("toolCall")
    if not isinstance(tool_call, dict):
        return {"decision": "allow"}

    args = tool_call.get("args")
    if not isinstance(args, dict):
        return {"decision": "allow"}

    raw_path = args.get("Path") or args.get("path")
    if not isinstance(raw_path, str) or not raw_path.strip():
        return {"decision": "allow"}

    target = Path(raw_path).expanduser()
    if not target.is_absolute():
        target = (Path.cwd() / target).resolve()
    else:
        target = target.resolve()

    git_ctx = _git_context(target)
    if git_ctx is not None:
        repo_root, branch = git_ctx
        try:
            rel_path = target.relative_to(repo_root).as_posix()
        except ValueError:
            rel_path = ""

        # 1. Interdire toute édition directe sur main (hors worktree dédié)
        in_worktree = ".worktrees" in repo_root.parts
        if branch == "main" and not in_worktree and not _env_flag("BLUEPRINT_ALLOW_MAIN_EDIT"):
            return {
                "decision": "deny",
                "reason": (
                    f"Edition directe sur la branche main refusee ({rel_path or target}). "
                    "Creez un worktree dedie avec `castor wt:create <branch>` avant toute modification "
                    "(cf. AGENTS.md)."
                ),
            }

        # 2. Protéger les fichiers de dépendances et garde-fous statiques
        if rel_path in GUARDED_REPO_FILES and not _env_flag("BLUEPRINT_ALLOW_GUARDED_FILES"):
            return {
                "decision": "deny",
                "reason": (
                    f"Modification du fichier protege `{rel_path}` refusee sans validation humaine "
                    "explicite (cf. AGENTS.md). Demandez validation avant de modifier les dependances "
                    "Composer ou les regles PHPStan/PHPArkitect "
                    "(deverrouillable via BLUEPRINT_ALLOW_GUARDED_FILES=1)."
                ),
            }

    # 3. Interdire l'ajout de @phpstan-ignore sans lien d'issue upstream dans les fichiers PHP
    if target.suffix.lower() == ".php":
        snippets = _collect_written_snippets(args)
        if _has_unjustified_phpstan_ignore(snippets):
            return {
                "decision": "deny",
                "reason": (
                    "Ajout de `@phpstan-ignore` sans lien d'issue upstream (`https://...`) refuse "
                    "(cf. AGENTS.md). Corrigez le typage ou documentez l'issue upstream sur la meme "
                    "ligne ou la ligne precedente."
                ),
            }

    return {"decision": "allow"}


def main() -> int:
    raw = sys.stdin.read()
    if not raw.strip():
        print("{}")
        return 0

    try:
        payload = json.loads(raw)
    except json.JSONDecodeError:
        print("{}")
        return 0

    if not isinstance(payload, dict):
        print("{}")
        return 0

    result = evaluate_payload(payload)
    print(json.dumps(result, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
