#!/usr/bin/env python3
"""Unit tests for .agents/tools/swarm_metrics.py."""

from __future__ import annotations

import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

TOOLS_DIR = Path(__file__).resolve().parent
SCRIPT = TOOLS_DIR / "swarm_metrics.py"
REPO_ROOT = TOOLS_DIR.parent.parent
BASELINE_JSON = REPO_ROOT / "docs" / "benchmarks" / "swarm-issue-5-baseline.json"


def run_cli(*args: str) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        [sys.executable, str(SCRIPT), *args],
        capture_output=True,
        text=True,
        check=True,
    )


class SwarmMetricsTest(unittest.TestCase):
    def _write_jsonl(self, path: Path, rows: list[dict]) -> None:
        path.parent.mkdir(parents=True, exist_ok=True)
        with path.open("w", encoding="utf-8") as fh:
            for row in rows:
                fh.write(json.dumps(row) + "\n")

    def test_analyzes_coordinator_and_discovers_worker(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            brain = Path(tmp)
            coord_id = "11111111-1111-4111-8111-111111111111"
            worker_id = "22222222-2222-4222-8222-222222222222"

            self._write_jsonl(
                brain / coord_id / ".system_generated" / "logs" / "transcript_full.jsonl",
                [
                    {
                        "type": "PLANNER_RESPONSE",
                        "model": "gemini-4-neon-high",
                        "input_tokens": 20_000,
                        "cache_read_tokens": 0,
                        "output_tokens": 500,
                        "thinking": "abcd" * 20,
                        "tool_calls": [{"name": "swarm", "args": {"action": "add", "name": "domain"}}],
                    },
                    {
                        "type": "GENERIC",
                        "content": f"spawned worker conversationId={worker_id}",
                    },
                    {
                        "type": "PLANNER_RESPONSE",
                        "model": "gemini-4-neon-high",
                        "input_tokens": 2_000,
                        "cache_read_tokens": 22_000,
                        "output_tokens": 300,
                    },
                ],
            )
            self._write_jsonl(
                brain / worker_id / ".system_generated" / "logs" / "transcript_full.jsonl",
                [
                    {
                        "type": "PLANNER_RESPONSE",
                        "model": "gemini-4-neon-high",
                        "input_tokens": 35_000,
                        "cache_read_tokens": 0,
                        "output_tokens": 1_200,
                    },
                    {
                        "type": "PLANNER_RESPONSE",
                        "model": "gemini-4-neon-high",
                        "input_tokens": 3_000,
                        "cache_read_tokens": 40_000,
                        "output_tokens": 1_000,
                    },
                ],
            )

            proc = run_cli(
                "--coordinator",
                coord_id,
                "--brain-dir",
                str(brain),
                "--label",
                "test-run",
                "--lines-added",
                "1000",
                "--format",
                "json",
            )
            data = json.loads(proc.stdout)

            self.assertEqual(data["model_primary"], "gemini-4-neon-high")
            self.assertEqual(data["totals"]["agents"], 2)
            self.assertEqual(data["totals"]["calls"], 4)
            self.assertEqual(data["totals"]["input_tokens"], 60_000)
            self.assertEqual(data["totals"]["cache_read_tokens"], 62_000)
            self.assertEqual(data["totals"]["output_tokens"], 3_000)
            self.assertEqual(data["totals"]["cache_miss_spikes_count"], 1)
            self.assertEqual(data["totals"]["cache_miss_spikes_tokens"], 35_000)
            self.assertEqual(data["totals"]["max_context_tokens"], 43_000)
            self.assertAlmostEqual(data["normalized"]["cache_read_per_100_loc"], 6200.0)
            self.assertAlmostEqual(data["normalized"]["output_per_line"], 3.0)

    def test_baseline_json_matches_issue_5_and_simulates_counterfactual(self) -> None:
        baseline = json.loads(BASELINE_JSON.read_text(encoding="utf-8"))
        self.assertEqual(baseline["totals"]["calls"], 671)
        self.assertEqual(baseline["totals"]["input_tokens"], 7_963_192)
        self.assertEqual(baseline["totals"]["cache_read_tokens"], 107_758_306)
        self.assertEqual(baseline["totals"]["output_tokens"], 728_284)

        sim = run_cli("--simulate-baseline", str(BASELINE_JSON), "--format", "json")
        projected = json.loads(sim.stdout)
        self.assertLess(projected["totals"]["cache_read_tokens"], baseline["totals"]["cache_read_tokens"] * 0.6)
        self.assertLess(
            projected["normalized"]["weighted_cost_per_100_loc"],
            baseline["normalized"]["weighted_cost_per_100_loc"] * 0.65,
        )

    def test_compare_files_outputs_markdown_table(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            sim_path = Path(tmp) / "projected.json"
            sim_proc = run_cli("--simulate-baseline", str(BASELINE_JSON), "--format", "json")
            sim_path.write_text(sim_proc.stdout, encoding="utf-8")

            cmp_proc = run_cli("--compare-files", str(BASELINE_JSON), str(sim_path))
            self.assertIn("Benchmark `/swarm` Avant / Après", cmp_proc.stdout)
            self.assertIn("Coût pondéré / 100 LOC", cmp_proc.stdout)
            self.assertNotIn("Avertissement : les modèles principaux diffèrent", cmp_proc.stdout)


if __name__ == "__main__":
    unittest.main()
