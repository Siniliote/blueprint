#!/usr/bin/env python3
"""Unit tests for Antigravity guardrail hooks in .agents/hooks/."""

from __future__ import annotations

import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

HOOKS_DIR = Path(__file__).resolve().parent
HOOKS_CONFIG = HOOKS_DIR.parent / "hooks.json"
GUARD_SCRIPT = HOOKS_DIR / "guard_swarm_model.py"
BUDGET_SCRIPT = HOOKS_DIR / "warn_context_budget.py"


def run_hook(script: Path, payload: dict | str, env: dict[str, str] | None = None) -> dict:
    stdin_text = payload if isinstance(payload, str) else json.dumps(payload)
    proc = subprocess.run(
        [sys.executable, str(script)],
        input=stdin_text,
        capture_output=True,
        text=True,
        check=True,
        env=env,
    )
    return json.loads(proc.stdout)


class HooksConfigTest(unittest.TestCase):
    def test_hooks_json_is_valid_and_references_existing_scripts(self) -> None:
        config = json.loads(HOOKS_CONFIG.read_text(encoding="utf-8"))
        self.assertIn("guard-swarm-model", config)
        self.assertIn("warn-context-budget", config)
        self.assertTrue(GUARD_SCRIPT.is_file())
        self.assertTrue(BUDGET_SCRIPT.is_file())


class GuardSwarmModelHookTest(unittest.TestCase):
    def test_denies_model_switch_for_all(self) -> None:
        out = run_hook(
            GUARD_SCRIPT,
            {
                "hookEventName": "PreToolUse",
                "toolCall": {
                    "id": "call_1",
                    "name": "swarm",
                    "args": {"action": "model", "name": "all", "model": "gemini-4-neon-medium"},
                },
            },
        )
        self.assertEqual(out.get("decision"), "deny")
        self.assertIn("name=\"all\"", out.get("reason", ""))
        self.assertTrue(set(out.keys()).issubset({"decision", "reason", "permissionOverrides", "overwrite"}))

    def test_allows_targeted_worker_model_switch(self) -> None:
        out = run_hook(
            GUARD_SCRIPT,
            {
                "hookEventName": "PreToolUse",
                "toolCall": {
                    "id": "call_2",
                    "name": "swarm",
                    "args": {"action": "model", "name": "interview-infra", "model": "gemini-4-neon-medium"},
                },
            },
        )
        self.assertEqual(out, {"decision": "allow"})

    def test_allows_self_model_switch_without_name(self) -> None:
        out = run_hook(
            GUARD_SCRIPT,
            {
                "hookEventName": "PreToolUse",
                "toolCall": {
                    "id": "call_3",
                    "name": "swarm",
                    "args": {"action": "model", "model": "gemini-4-neon-medium"},
                },
            },
        )
        self.assertEqual(out, {"decision": "allow"})

    def test_allows_non_model_swarm_action(self) -> None:
        out = run_hook(
            GUARD_SCRIPT,
            {
                "hookEventName": "PreToolUse",
                "toolCall": {
                    "id": "call_4",
                    "name": "swarm",
                    "args": {"action": "status"},
                },
            },
        )
        self.assertEqual(out, {"decision": "allow"})

    def test_fails_open_on_invalid_json(self) -> None:
        out = run_hook(GUARD_SCRIPT, "not-json")
        self.assertEqual(out, {})


class WarnContextBudgetHookTest(unittest.TestCase):
    def _write_transcript(self, path: Path, entries: list[dict]) -> None:
        with path.open("w", encoding="utf-8") as fh:
            for entry in entries:
                fh.write(json.dumps(entry) + "\n")

    def test_skips_when_invocation_num_is_nonzero(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            transcript = Path(tmp) / "transcript.jsonl"
            self._write_transcript(
                transcript,
                [{"type": "PLANNER_RESPONSE", "input_tokens": 20_000, "cache_read_tokens": 180_000}],
            )
            out = run_hook(
                BUDGET_SCRIPT,
                {
                    "hookEventName": "PreInvocation",
                    "invocationNum": 1,
                    "conversationId": "conv-1",
                    "transcriptPath": str(transcript),
                    "artifactDirectoryPath": tmp,
                },
            )
            self.assertEqual(out, {})

    def test_emits_once_per_threshold_and_resets_after_compact(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            transcript = Path(tmp) / "transcript.jsonl"
            base_payload = {
                "hookEventName": "PreInvocation",
                "invocationNum": 0,
                "conversationId": "conv-2",
                "transcriptPath": str(transcript),
                "artifactDirectoryPath": tmp,
            }

            # Below threshold -> silent
            self._write_transcript(
                transcript,
                [{"type": "PLANNER_RESPONSE", "input_tokens": 10_000, "cache_read_tokens": 90_000}],
            )
            self.assertEqual(run_hook(BUDGET_SCRIPT, base_payload), {})

            # Cross 150k -> emits once with valid protojson shape
            self._write_transcript(
                transcript,
                [
                    {"type": "PLANNER_RESPONSE", "input_tokens": 12_000, "cache_read_tokens": 148_000},
                    {"type": "GENERIC", "content": "tool output"},
                ],
            )
            first = run_hook(BUDGET_SCRIPT, base_payload)
            self.assertEqual(set(first.keys()), {"injectSteps"})
            self.assertEqual(len(first["injectSteps"]), 1)
            msg = first["injectSteps"][0]["systemMessage"]["systemMessage"]
            self.assertIn("160 000", msg)
            self.assertIn("150 000", msg)

            # Still in 150k bucket (180k) -> debounced (silent)
            self._write_transcript(
                transcript,
                [{"type": "PLANNER_RESPONSE", "input_tokens": 10_000, "cache_read_tokens": 170_000}],
            )
            self.assertEqual(run_hook(BUDGET_SCRIPT, base_payload), {})

            # Cross 220k -> emits second alert
            self._write_transcript(
                transcript,
                [{"type": "PLANNER_RESPONSE", "input_tokens": 15_000, "cache_read_tokens": 215_000}],
            )
            second = run_hook(BUDGET_SCRIPT, base_payload)
            msg2 = second["injectSteps"][0]["systemMessage"]["systemMessage"]
            self.assertIn("230 000", msg2)
            self.assertIn("220 000", msg2)

            # After /compact drops context below 150k -> resets state
            self._write_transcript(
                transcript,
                [{"type": "PLANNER_RESPONSE", "input_tokens": 5_000, "cache_read_tokens": 40_000}],
            )
            self.assertEqual(run_hook(BUDGET_SCRIPT, base_payload), {})

            # Crossing 150k again after compact emits again
            self._write_transcript(
                transcript,
                [{"type": "PLANNER_RESPONSE", "input_tokens": 10_000, "cache_read_tokens": 145_000}],
            )
            third = run_hook(BUDGET_SCRIPT, base_payload)
            self.assertIn("injectSteps", third)


if __name__ == "__main__":
    unittest.main()
