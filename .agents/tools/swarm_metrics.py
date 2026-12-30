#!/usr/bin/env python3
"""Compute and compare /swarm token consumption metrics from Antigravity transcripts."""

from __future__ import annotations

import argparse
import json
import re
import subprocess
import sys
from pathlib import Path
from typing import Any

DEFAULT_BRAIN_DIR = Path.home() / ".gemini" / "antigravity" / "brain"
DEFAULT_CACHE_MISS_THRESHOLD = 30_000
DEFAULT_WEIGHT_INPUT = 1.0
DEFAULT_WEIGHT_CACHE = 0.1
DEFAULT_WEIGHT_OUTPUT = 5.0

UUID_RE = re.compile(r"[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}", re.IGNORECASE)
SHORTSTAT_FILES_RE = re.compile(r"(\d+)\s+files?\s+changed")
SHORTSTAT_INS_RE = re.compile(r"(\d+)\s+insertions?\(\+\)")
SHORTSTAT_DEL_RE = re.compile(r"(\d+)\s+deletions?\(-\)")


def resolve_transcript_path(target: str, brain_dir: Path) -> Path:
    candidate = Path(target)
    if candidate.is_file():
        return candidate
    if candidate.is_dir():
        for name in ("transcript_full.jsonl", "transcript.jsonl"):
            nested = candidate / ".system_generated" / "logs" / name
            if nested.is_file():
                return nested
            direct = candidate / name
            if direct.is_file():
                return direct

    conv_dir = brain_dir / target / ".system_generated" / "logs"
    for name in ("transcript_full.jsonl", "transcript.jsonl"):
        path = conv_dir / name
        if path.is_file():
            return path

    raise FileNotFoundError(f"Transcript introuvable pour '{target}' (brain_dir={brain_dir}).")


def discover_linked_conversations(transcript_path: Path, brain_dir: Path, exclude_id: str | None = None) -> list[str]:
    found: list[str] = []
    seen: set[str] = set()
    if exclude_id:
        seen.add(exclude_id.lower())

    with transcript_path.open("r", encoding="utf-8") as fh:
        for line in fh:
            if not line.strip():
                continue
            for match in UUID_RE.findall(line):
                cid = match.lower()
                if cid in seen:
                    continue
                logs_dir = brain_dir / cid / ".system_generated" / "logs"
                if (logs_dir / "transcript_full.jsonl").is_file() or (logs_dir / "transcript.jsonl").is_file():
                    seen.add(cid)
                    found.append(cid)

    return found


def estimate_tokens(text: Any) -> int:
    if text is None:
        return 0
    if isinstance(text, str):
        return (len(text) + 3) // 4
    try:
        serialized = json.dumps(text, ensure_ascii=False)
    except TypeError:
        serialized = str(text)
    return (len(serialized) + 3) // 4


def analyze_transcript(
    label: str,
    transcript_path: Path,
    cache_miss_threshold: int = DEFAULT_CACHE_MISS_THRESHOLD,
) -> dict[str, Any]:
    calls = 0
    input_tokens = 0
    cache_read_tokens = 0
    output_tokens = 0
    max_context = 0
    context_sum = 0
    spike_count = 0
    spike_tokens = 0
    thinking_est = 0
    models: dict[str, dict[str, int]] = {}
    tool_out_est: dict[str, int] = {}
    tool_in_est: dict[str, int] = {}
    pending_tools: list[str] = []

    with transcript_path.open("r", encoding="utf-8") as fh:
        for line in fh:
            if not line.strip():
                continue
            try:
                record = json.loads(line)
            except json.JSONDecodeError:
                continue
            if not isinstance(record, dict):
                continue

            rec_type = record.get("type")
            if rec_type == "PLANNER_RESPONSE":
                calls += 1
                inp = int(record.get("input_tokens") or 0)
                cache = int(record.get("cache_read_tokens") or 0)
                out = int(record.get("output_tokens") or 0)
                ctx = inp + cache

                input_tokens += inp
                cache_read_tokens += cache
                output_tokens += out
                context_sum += ctx
                if ctx > max_context:
                    max_context = ctx

                if inp > cache_miss_threshold and (cache == 0 or inp > cache):
                    spike_count += 1
                    spike_tokens += inp

                model_name = str(record.get("model") or "unknown")
                m_bucket = models.setdefault(
                    model_name,
                    {"calls": 0, "input_tokens": 0, "cache_read_tokens": 0, "output_tokens": 0},
                )
                m_bucket["calls"] += 1
                m_bucket["input_tokens"] += inp
                m_bucket["cache_read_tokens"] += cache
                m_bucket["output_tokens"] += out

                thinking_est += estimate_tokens(record.get("thinking"))

                tool_calls = record.get("tool_calls")
                if isinstance(tool_calls, list):
                    for call in tool_calls:
                        if not isinstance(call, dict):
                            continue
                        t_name = str(call.get("name") or "unknown")
                        tool_out_est[t_name] = tool_out_est.get(t_name, 0) + estimate_tokens(call.get("args"))
                        pending_tools.append(t_name)

            elif rec_type == "GENERIC":
                content = record.get("content")
                t_name = pending_tools.pop(0) if pending_tools else "generic"
                tool_in_est[t_name] = tool_in_est.get(t_name, 0) + estimate_tokens(content)

            elif rec_type == "SYSTEM_MESSAGE":
                tool_in_est["system_message"] = tool_in_est.get("system_message", 0) + estimate_tokens(
                    record.get("content")
                )

    total_in = input_tokens + cache_read_tokens
    return {
        "label": label,
        "transcript": str(transcript_path),
        "calls": calls,
        "max_context_tokens": max_context,
        "avg_context_tokens": round(context_sum / calls) if calls else 0,
        "cache_hit_ratio": round(cache_read_tokens / total_in, 4) if total_in else 0.0,
        "input_tokens": input_tokens,
        "cache_miss_spikes_count": spike_count,
        "cache_miss_spikes_tokens": spike_tokens,
        "cache_read_tokens": cache_read_tokens,
        "output_tokens": output_tokens,
        "thinking_est_tokens": thinking_est,
        "models": models,
        "tool_input_est_tokens": tool_in_est,
        "tool_output_est_tokens": tool_out_est,
    }


def read_git_delivery_stats(git_range: str, repo_dir: Path) -> dict[str, int]:
    diff_proc = subprocess.run(
        ["git", "-C", str(repo_dir), "diff", "--shortstat", git_range],
        capture_output=True,
        text=True,
        check=True,
    )
    stat_line = diff_proc.stdout.strip()
    files_m = SHORTSTAT_FILES_RE.search(stat_line)
    ins_m = SHORTSTAT_INS_RE.search(stat_line)
    del_m = SHORTSTAT_DEL_RE.search(stat_line)

    rev_proc = subprocess.run(
        ["git", "-C", str(repo_dir), "rev-list", "--count", git_range],
        capture_output=True,
        text=True,
        check=False,
    )
    commits = int(rev_proc.stdout.strip()) if rev_proc.returncode == 0 and rev_proc.stdout.strip().isdigit() else 0

    return {
        "files_changed": int(files_m.group(1)) if files_m else 0,
        "lines_added": int(ins_m.group(1)) if ins_m else 0,
        "lines_deleted": int(del_m.group(1)) if del_m else 0,
        "commits": commits,
    }


def compute_normalized(
    totals: dict[str, Any],
    delivery: dict[str, Any],
    weight_input: float = DEFAULT_WEIGHT_INPUT,
    weight_cache: float = DEFAULT_WEIGHT_CACHE,
    weight_output: float = DEFAULT_WEIGHT_OUTPUT,
) -> dict[str, Any]:
    inp = int(totals.get("input_tokens") or 0)
    organic = int(totals.get("organic_input_tokens") or 0)
    cache = int(totals.get("cache_read_tokens") or 0)
    out = int(totals.get("output_tokens") or 0)
    lines_added = int(delivery.get("lines_added") or 0)

    weighted = round(inp * weight_input + cache * weight_cache + out * weight_output, 2)

    if lines_added > 0:
        factor = 100.0 / lines_added
        return {
            "weights": {
                "input": weight_input,
                "cache_read": weight_cache,
                "output": weight_output,
            },
            "input_per_100_loc": round(inp * factor, 2),
            "organic_input_per_100_loc": round(organic * factor, 2),
            "cache_read_per_100_loc": round(cache * factor, 2),
            "output_per_100_loc": round(out * factor, 2),
            "output_per_line": round(out / lines_added, 2),
            "weighted_cost_tokens": weighted,
            "weighted_cost_per_100_loc": round(weighted * factor, 2),
        }

    return {
        "weights": {
            "input": weight_input,
            "cache_read": weight_cache,
            "output": weight_output,
        },
        "input_per_100_loc": None,
        "organic_input_per_100_loc": None,
        "cache_read_per_100_loc": None,
        "output_per_100_loc": None,
        "output_per_line": None,
        "weighted_cost_tokens": weighted,
        "weighted_cost_per_100_loc": None,
    }


def aggregate_session(
    label: str,
    agent_reports: list[dict[str, Any]],
    delivery: dict[str, Any],
    weight_input: float = DEFAULT_WEIGHT_INPUT,
    weight_cache: float = DEFAULT_WEIGHT_CACHE,
    weight_output: float = DEFAULT_WEIGHT_OUTPUT,
) -> dict[str, Any]:
    calls = sum(a["calls"] for a in agent_reports)
    inp = sum(a["input_tokens"] for a in agent_reports)
    cache = sum(a["cache_read_tokens"] for a in agent_reports)
    out = sum(a["output_tokens"] for a in agent_reports)
    spikes_count = sum(a["cache_miss_spikes_count"] for a in agent_reports)
    spikes_tokens = sum(a["cache_miss_spikes_tokens"] for a in agent_reports)
    organic = max(0, inp - spikes_tokens)
    total_in = inp + cache

    max_agent = max(agent_reports, key=lambda a: a["max_context_tokens"]) if agent_reports else None

    models: dict[str, dict[str, int]] = {}
    tools_in: dict[str, int] = {}
    tools_out: dict[str, int] = {}
    thinking_total = 0

    for agent in agent_reports:
        thinking_total += agent["thinking_est_tokens"]
        for m_name, m_stats in agent["models"].items():
            bucket = models.setdefault(
                m_name,
                {"calls": 0, "input_tokens": 0, "cache_read_tokens": 0, "output_tokens": 0},
            )
            for key in ("calls", "input_tokens", "cache_read_tokens", "output_tokens"):
                bucket[key] += m_stats[key]
        for t_name, val in agent["tool_input_est_tokens"].items():
            tools_in[t_name] = tools_in.get(t_name, 0) + val
        for t_name, val in agent["tool_output_est_tokens"].items():
            tools_out[t_name] = tools_out.get(t_name, 0) + val

    primary_model = max(models.items(), key=lambda item: item[1]["calls"])[0] if models else "unknown"

    totals = {
        "agents": len(agent_reports),
        "calls": calls,
        "input_tokens": inp,
        "cache_read_tokens": cache,
        "output_tokens": out,
        "cache_hit_ratio": round(cache / total_in, 4) if total_in else 0.0,
        "cache_miss_spikes_count": spikes_count,
        "cache_miss_spikes_tokens": spikes_tokens,
        "cache_miss_spikes_ratio": round(spikes_tokens / inp, 4) if inp else 0.0,
        "organic_input_tokens": organic,
        "avg_context_tokens": round(total_in / calls) if calls else 0,
        "max_context_tokens": max_agent["max_context_tokens"] if max_agent else 0,
        "max_context_agent": max_agent["label"] if max_agent else None,
    }

    normalized = compute_normalized(
        totals=totals,
        delivery=delivery,
        weight_input=weight_input,
        weight_cache=weight_cache,
        weight_output=weight_output,
    )

    return {
        "schema_version": 1,
        "label": label,
        "model_primary": primary_model,
        "models": models,
        "totals": totals,
        "delivery": delivery,
        "normalized": normalized,
        "agents": [
            {
                "label": a["label"],
                "calls": a["calls"],
                "max_context_tokens": a["max_context_tokens"],
                "avg_context_tokens": a["avg_context_tokens"],
                "cache_hit_ratio": a["cache_hit_ratio"],
                "input_tokens": a["input_tokens"],
                "cache_miss_spikes_count": a["cache_miss_spikes_count"],
                "cache_miss_spikes_tokens": a["cache_miss_spikes_tokens"],
                "cache_read_tokens": a["cache_read_tokens"],
                "output_tokens": a["output_tokens"],
            }
            for a in agent_reports
        ],
        "tools_estimated_tokens": {
            "thinking_output": thinking_total,
            "input_by_tool": dict(sorted(tools_in.items(), key=lambda kv: kv[1], reverse=True)),
            "output_by_tool": dict(sorted(tools_out.items(), key=lambda kv: kv[1], reverse=True)),
        },
    }


def fmt_int(value: int | float | None) -> str:
    if value is None:
        return "n/a"
    return f"{round(value):,}".replace(",", " ")


def fmt_pct(ratio: float | None) -> str:
    if ratio is None:
        return "n/a"
    return f"{ratio * 100:.1f} %"


def fmt_delta(before: float | int | None, after: float | int | None) -> str:
    if before is None or after is None or before == 0:
        return "n/a"
    diff = after - before
    pct = (diff / before) * 100.0
    sign = "+" if diff > 0 else ""
    return f"{sign}{pct:.1f} %"


def render_summary_markdown(report: dict[str, Any]) -> str:
    totals = report["totals"]
    delivery = report["delivery"]
    norm = report["normalized"]

    lines = [
        f"# Métriques `/swarm` : {report['label']}",
        "",
        f"- Modèle principal : `{report['model_primary']}`",
        f"- Agents analysés : {totals['agents']} ({totals['calls']} appels LLM)",
        f"- Livraison : {delivery.get('files_changed', 0)} fichiers (+{fmt_int(delivery.get('lines_added', 0))} / -{fmt_int(delivery.get('lines_deleted', 0))})",
        "",
        "| Indicateur | Mesure |",
        "| --- | ---: |",
        f"| Entrée fraîche (`input_tokens`) | {fmt_int(totals['input_tokens'])} |",
        f"| Dont pics cache-miss (`> 30k`) | {fmt_int(totals['cache_miss_spikes_tokens'])} ({totals['cache_miss_spikes_count']} pics, {fmt_pct(totals['cache_miss_spikes_ratio'])}) |",
        f"| Entrée relue en cache (`cache_read_tokens`) | {fmt_int(totals['cache_read_tokens'])} ({fmt_pct(totals['cache_hit_ratio'])}) |",
        f"| Sortie générée (`output_tokens`) | {fmt_int(totals['output_tokens'])} |",
        f"| Contexte moyen / appel | {fmt_int(totals['avg_context_tokens'])} |",
        f"| Contexte max ({totals.get('max_context_agent') or 'n/a'}) | {fmt_int(totals['max_context_tokens'])} |",
        f"| Coût pondéré équivalent | {fmt_int(norm['weighted_cost_tokens'])} eq-tok |",
        f"| `cache_read_tokens` / 100 LOC | {fmt_int(norm['cache_read_per_100_loc'])} |",
        f"| `input_tokens` / 100 LOC | {fmt_int(norm['input_per_100_loc'])} |",
        f"| Coût pondéré / 100 LOC | {fmt_int(norm['weighted_cost_per_100_loc'])} eq-tok |",
    ]
    return "\n".join(lines) + "\n"


def render_comparison_markdown(baseline: dict[str, Any], candidate: dict[str, Any]) -> str:
    bt, ct = baseline["totals"], candidate["totals"]
    bn, cn = baseline["normalized"], candidate["normalized"]
    bd, cd = baseline["delivery"], candidate["delivery"]

    lines = [
        f"# Benchmark `/swarm` Avant / Après : `{baseline['label']}` vs `{candidate['label']}`",
        "",
        f"- Modèle baseline : `{baseline['model_primary']}`",
        f"- Modèle candidat : `{candidate['model_primary']}`",
    ]

    if baseline["model_primary"] != candidate["model_primary"]:
        lines.append(
            "- Avertissement : les modèles principaux diffèrent, la comparaison n'est pas à modèle constant."
        )

    lines.extend(
        [
            "",
            "| KPI | Avant (`" + baseline["label"] + "`) | Après (`" + candidate["label"] + "`) | Écart |",
            "| --- | ---: | ---: | ---: |",
            f"| Contexte moyen / appel | {fmt_int(bt['avg_context_tokens'])} | {fmt_int(ct['avg_context_tokens'])} | {fmt_delta(bt['avg_context_tokens'], ct['avg_context_tokens'])} |",
            f"| Contexte max d'un agent | {fmt_int(bt['max_context_tokens'])} | {fmt_int(ct['max_context_tokens'])} | {fmt_delta(bt['max_context_tokens'], ct['max_context_tokens'])} |",
            f"| Part pics cache-miss (`> 30k`) dans `input` | {fmt_pct(bt['cache_miss_spikes_ratio'])} | {fmt_pct(ct['cache_miss_spikes_ratio'])} | {fmt_delta(bt['cache_miss_spikes_ratio'], ct['cache_miss_spikes_ratio'])} |",
            f"| `cache_read_tokens` / 100 LOC | {fmt_int(bn['cache_read_per_100_loc'])} | {fmt_int(cn['cache_read_per_100_loc'])} | {fmt_delta(bn['cache_read_per_100_loc'], cn['cache_read_per_100_loc'])} |",
            f"| `input_tokens` frais / 100 LOC | {fmt_int(bn['input_per_100_loc'])} | {fmt_int(cn['input_per_100_loc'])} | {fmt_delta(bn['input_per_100_loc'], cn['input_per_100_loc'])} |",
            f"| `input_tokens` organiques / 100 LOC | {fmt_int(bn['organic_input_per_100_loc'])} | {fmt_int(cn['organic_input_per_100_loc'])} | {fmt_delta(bn['organic_input_per_100_loc'], cn['organic_input_per_100_loc'])} |",
            f"| `output_tokens` / ligne ajoutée | {bn['output_per_line']} | {cn['output_per_line']} | {fmt_delta(bn['output_per_line'], cn['output_per_line'])} |",
            f"| Coût pondéré / 100 LOC (`in + 0.1*cache + 5*out`) | {fmt_int(bn['weighted_cost_per_100_loc'])} | {fmt_int(cn['weighted_cost_per_100_loc'])} | {fmt_delta(bn['weighted_cost_per_100_loc'], cn['weighted_cost_per_100_loc'])} |",
            f"| Lignes ajoutées (périmètre livré) | {fmt_int(bd.get('lines_added'))} | {fmt_int(cd.get('lines_added'))} | {fmt_delta(bd.get('lines_added'), cd.get('lines_added'))} |",
        ]
    )

    if bd.get("infection_msi") is not None or cd.get("infection_msi") is not None:
        lines.append(
            f"| Garde-fou qualité Infection MSI | {bd.get('infection_msi', 'n/a')} % | {cd.get('infection_msi', 'n/a')} % | {fmt_delta(bd.get('infection_msi'), cd.get('infection_msi'))} |"
        )

    return "\n".join(lines) + "\n"


def simulate_counterfactual(baseline: dict[str, Any]) -> dict[str, Any]:
    """Level-2 counterfactual projection from a baseline report (zero LLM tokens)."""
    bt = baseline["totals"]
    bd = baseline["delivery"]
    bn = baseline["normalized"]
    weights = bn.get("weights", {})
    w_in = float(weights.get("input", DEFAULT_WEIGHT_INPUT))
    w_cache = float(weights.get("cache_read", DEFAULT_WEIGHT_CACHE))
    w_out = float(weights.get("output", DEFAULT_WEIGHT_OUTPUT))

    # Conservative counterfactual estimates:
    # 1. Eliminate ~89 % of cache-miss spikes (18/21 spikes caused by model name="all").
    # 2. Reduce cache_read_tokens by 45 % via per-slice worker renewal and thin coordinator.
    # 3. Reduce organic input by 15 % via --jq, summary.json, and non-duplicated plans.
    projected_spikes = round(bt["cache_miss_spikes_tokens"] * 0.11)
    projected_organic = round(bt["organic_input_tokens"] * 0.85)
    projected_input = projected_spikes + projected_organic
    projected_cache = round(bt["cache_read_tokens"] * 0.55)
    projected_output = round(bt["output_tokens"] * 0.96)
    projected_total_in = projected_input + projected_cache

    projected_totals = {
        **bt,
        "input_tokens": projected_input,
        "cache_read_tokens": projected_cache,
        "output_tokens": projected_output,
        "cache_hit_ratio": round(projected_cache / projected_total_in, 4) if projected_total_in else 0.0,
        "cache_miss_spikes_count": max(1, round(bt["cache_miss_spikes_count"] * 0.15)),
        "cache_miss_spikes_tokens": projected_spikes,
        "cache_miss_spikes_ratio": round(projected_spikes / projected_input, 4) if projected_input else 0.0,
        "organic_input_tokens": projected_organic,
        "avg_context_tokens": round(projected_total_in / bt["calls"]) if bt["calls"] else 0,
        "max_context_tokens": round(bt["max_context_tokens"] * 0.43),
    }

    return {
        "schema_version": 1,
        "label": f"{baseline['label']}-projected",
        "model_primary": baseline["model_primary"],
        "models": baseline["models"],
        "totals": projected_totals,
        "delivery": bd,
        "normalized": compute_normalized(projected_totals, bd, w_in, w_cache, w_out),
    }


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Compute and compare /swarm token metrics from Antigravity transcripts."
    )
    parser.add_argument("--coordinator", default=None, help="Coordinator conversation ID or transcript path.")
    parser.add_argument(
        "--conversations",
        default=None,
        help="Comma-separated worker conversation IDs or transcript paths.",
    )
    parser.add_argument(
        "--transcript",
        action="append",
        default=[],
        help="Explicit labeled transcript as label=path (repeatable).",
    )
    parser.add_argument("--no-discover", action="store_true", help="Disable auto-discovery of linked workers.")
    parser.add_argument("--brain-dir", default=str(DEFAULT_BRAIN_DIR), help="Antigravity brain root directory.")
    parser.add_argument("--label", default="swarm-session", help="Label for this benchmark report.")
    parser.add_argument("--git-range", default=None, help="Git range (e.g. main..HEAD) to compute LOC stats.")
    parser.add_argument("--repo-dir", default=".", help="Git repository path for --git-range.")
    parser.add_argument("--lines-added", type=int, default=0, help="Override delivered lines added.")
    parser.add_argument("--lines-deleted", type=int, default=0, help="Override delivered lines deleted.")
    parser.add_argument("--files-changed", type=int, default=0, help="Override delivered files changed.")
    parser.add_argument("--infection-msi", type=float, default=None, help="Optional Infection MSI percentage.")
    parser.add_argument(
        "--cache-miss-threshold",
        type=int,
        default=DEFAULT_CACHE_MISS_THRESHOLD,
        help="Minimum fresh input_tokens defining a cache-miss spike.",
    )
    parser.add_argument("--weight-input", type=float, default=DEFAULT_WEIGHT_INPUT)
    parser.add_argument("--weight-cache", type=float, default=DEFAULT_WEIGHT_CACHE)
    parser.add_argument("--weight-output", type=float, default=DEFAULT_WEIGHT_OUTPUT)
    parser.add_argument("--output-json", default=None, help="Write JSON report to this file.")
    parser.add_argument("--compare", default=None, help="Baseline JSON file to compare against.")
    parser.add_argument(
        "--compare-files",
        nargs=2,
        metavar=("BASELINE_JSON", "CANDIDATE_JSON"),
        default=None,
        help="Compare two saved benchmark JSON reports directly.",
    )
    parser.add_argument(
        "--simulate-baseline",
        default=None,
        help="Run level-2 counterfactual projection against a saved baseline JSON.",
    )
    parser.add_argument("--format", choices=("markdown", "json"), default="markdown")
    return parser.parse_args(argv)


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)

    if args.compare_files:
        baseline = json.loads(Path(args.compare_files[0]).read_text(encoding="utf-8"))
        candidate = json.loads(Path(args.compare_files[1]).read_text(encoding="utf-8"))
        if args.format == "json":
            print(json.dumps({"baseline": baseline, "candidate": candidate}, indent=2, ensure_ascii=False))
        else:
            print(render_comparison_markdown(baseline, candidate), end="")
        return 0

    if args.simulate_baseline:
        baseline = json.loads(Path(args.simulate_baseline).read_text(encoding="utf-8"))
        projected = simulate_counterfactual(baseline)
        if args.format == "json":
            print(json.dumps(projected, indent=2, ensure_ascii=False))
        else:
            print(render_comparison_markdown(baseline, projected), end="")
        return 0

    brain_dir = Path(args.brain_dir)
    targets: list[tuple[str, Path]] = []
    seen_paths: set[Path] = set()

    def add_target(label: str, path: Path) -> None:
        resolved = path.resolve()
        if resolved in seen_paths:
            return
        seen_paths.add(resolved)
        targets.append((label, resolved))

    if args.coordinator:
        coord_path = resolve_transcript_path(args.coordinator, brain_dir)
        add_target("coordinator", coord_path)
        if not args.no_discover:
            coord_id = args.coordinator if UUID_RE.fullmatch(args.coordinator) else None
            for idx, cid in enumerate(discover_linked_conversations(coord_path, brain_dir, exclude_id=coord_id), 1):
                add_target(f"worker-{idx}", resolve_transcript_path(cid, brain_dir))

    if args.conversations:
        for idx, item in enumerate(args.conversations.split(","), 1):
            item = item.strip()
            if not item:
                continue
            add_target(f"agent-{idx}", resolve_transcript_path(item, brain_dir))

    for spec in args.transcript:
        if "=" not in spec:
            raise ValueError(f"Format attendu pour --transcript : label=path (reçu '{spec}').")
        label, path_str = spec.split("=", 1)
        add_target(label.strip(), resolve_transcript_path(path_str.strip(), brain_dir))

    if not targets:
        print(
            "Erreur : fournissez --coordinator, --conversations, --transcript, --compare-files ou --simulate-baseline.",
            file=sys.stderr,
        )
        return 2

    agent_reports = [
        analyze_transcript(label, path, cache_miss_threshold=args.cache_miss_threshold)
        for label, path in targets
    ]

    delivery = {
        "files_changed": args.files_changed,
        "lines_added": args.lines_added,
        "lines_deleted": args.lines_deleted,
        "commits": 0,
    }
    if args.git_range:
        delivery = read_git_delivery_stats(args.git_range, Path(args.repo_dir))
    if args.infection_msi is not None:
        delivery["infection_msi"] = args.infection_msi

    report = aggregate_session(
        label=args.label,
        agent_reports=agent_reports,
        delivery=delivery,
        weight_input=args.weight_input,
        weight_cache=args.weight_cache,
        weight_output=args.weight_output,
    )

    if args.output_json:
        out_path = Path(args.output_json)
        out_path.parent.mkdir(parents=True, exist_ok=True)
        out_path.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

    if args.compare:
        baseline = json.loads(Path(args.compare).read_text(encoding="utf-8"))
        if args.format == "json":
            print(json.dumps({"baseline": baseline, "candidate": report}, indent=2, ensure_ascii=False))
        else:
            print(render_comparison_markdown(baseline, report), end="")
        return 0

    if args.format == "json":
        print(json.dumps(report, indent=2, ensure_ascii=False))
    else:
        print(render_summary_markdown(report), end="")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
