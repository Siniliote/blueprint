#!/usr/bin/env python3
"""Antigravity PreToolUse hook blocking global swarm model switches (name="all")."""

from __future__ import annotations

import json
import sys
from typing import Any


DENY_REASON = (
    'Bascule globale swarm(action="model", name="all") refusee (cf. AGENTS.md et '
    "docs/ai/swarm-tokens-issue-5.md) : cette action reveille les workers inactifs et "
    "invalide leur cache prompt. Ciblez nommement le ou les workers actifs uniquement."
)


def evaluate_payload(payload: dict[str, Any]) -> dict[str, Any]:
    tool_call = payload.get("toolCall")
    if not isinstance(tool_call, dict):
        return {"decision": "allow"}

    args = tool_call.get("args")
    if not isinstance(args, dict):
        return {"decision": "allow"}

    action = str(args.get("action", "")).strip().lower()
    name = str(args.get("name", "")).strip().lower()

    if action == "model" and name == "all":
        return {
            "decision": "deny",
            "reason": DENY_REASON,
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
