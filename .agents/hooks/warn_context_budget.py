#!/usr/bin/env python3
"""Antigravity PreInvocation hook alerting once per context-size threshold."""

from __future__ import annotations

import json
import os
import sys
from pathlib import Path
from typing import Any

DEFAULT_THRESHOLDS = (150_000, 220_000)
TAIL_CHUNK_BYTES = 262_144
MAX_SCAN_BYTES = 4 * 1024 * 1024


def parse_thresholds(raw: str | None) -> tuple[int, ...]:
    if not raw or not raw.strip():
        return DEFAULT_THRESHOLDS
    values: list[int] = []
    for part in raw.split(","):
        part = part.strip()
        if not part:
            continue
        try:
            num = int(part)
        except ValueError:
            continue
        if num > 0:
            values.append(num)
    return tuple(sorted(set(values))) if values else DEFAULT_THRESHOLDS


def read_last_context_tokens(transcript_path: Path) -> int | None:
    if not transcript_path.is_file():
        return None

    size = transcript_path.stat().st_size
    if size <= 0:
        return None

    bytes_read = 0
    buffer = b""
    with transcript_path.open("rb") as fh:
        pos = size
        while pos > 0 and bytes_read < MAX_SCAN_BYTES:
            chunk_size = min(TAIL_CHUNK_BYTES, pos)
            pos -= chunk_size
            fh.seek(pos)
            chunk = fh.read(chunk_size)
            bytes_read += chunk_size
            buffer = chunk + buffer

            lines = buffer.splitlines()
            start_idx = 1 if pos > 0 else 0
            for raw_line in reversed(lines[start_idx:]):
                if b"PLANNER_RESPONSE" not in raw_line:
                    continue
                try:
                    record = json.loads(raw_line.decode("utf-8"))
                except (UnicodeDecodeError, json.JSONDecodeError):
                    continue
                if isinstance(record, dict) and record.get("type") == "PLANNER_RESPONSE":
                    input_tokens = int(record.get("input_tokens") or 0)
                    cache_read = int(record.get("cache_read_tokens") or 0)
                    return input_tokens + cache_read

            buffer = lines[0] if pos > 0 and lines else b""

    return None


def load_state(state_path: Path) -> dict[str, int]:
    if not state_path.is_file():
        return {}
    try:
        data = json.loads(state_path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        return {}
    if not isinstance(data, dict):
        return {}
    cleaned: dict[str, int] = {}
    for key, val in data.items():
        if isinstance(key, str) and isinstance(val, int):
            cleaned[key] = val
    return cleaned


def save_state(state_path: Path, state: dict[str, int]) -> None:
    try:
        state_path.parent.mkdir(parents=True, exist_ok=True)
        tmp_path = state_path.with_suffix(".tmp")
        tmp_path.write_text(json.dumps(state, indent=2, sort_keys=True) + "\n", encoding="utf-8")
        tmp_path.replace(state_path)
    except OSError:
        return


def format_tokens(count: int) -> str:
    return f"{count:,}".replace(",", " ")


def evaluate_payload(payload: dict[str, Any], thresholds: tuple[int, ...] = DEFAULT_THRESHOLDS) -> dict[str, Any]:
    if int(payload.get("invocationNum") or 0) != 0:
        return {}

    transcript_raw = payload.get("transcriptPath")
    if not isinstance(transcript_raw, str) or not transcript_raw.strip():
        return {}

    context_tokens = read_last_context_tokens(Path(transcript_raw))
    if context_tokens is None:
        return {}

    conversation_id = str(payload.get("conversationId") or "default")
    artifact_dir_raw = payload.get("artifactDirectoryPath")
    state_path = (
        Path(artifact_dir_raw) / "scratch" / ".hook_state.json"
        if isinstance(artifact_dir_raw, str) and artifact_dir_raw.strip()
        else None
    )
    state = load_state(state_path) if state_path is not None else {}

    if context_tokens < thresholds[0]:
        if state_path is not None and conversation_id in state:
            state.pop(conversation_id, None)
            save_state(state_path, state)
        return {}

    crossed_bucket = max(threshold for threshold in thresholds if context_tokens >= threshold)
    previous_bucket = state.get(conversation_id, 0)
    if previous_bucket >= crossed_bucket:
        return {}

    if state_path is not None:
        state[conversation_id] = crossed_bucket
        save_state(state_path, state)

    message = (
        f"[Budget contexte] La fenetre de contexte atteint {format_tokens(context_tokens)} tokens "
        f"(seuil {format_tokens(crossed_bucket)}). Entre deux tranches, lancez /compact dans le "
        "coordinateur ou renouvelez les workers (kill puis add) pour limiter la croissance de cache_read_tokens."
    )

    return {
        "injectSteps": [
            {
                "systemMessage": {
                    "systemMessage": message,
                }
            }
        ]
    }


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

    thresholds = parse_thresholds(os.environ.get("BLUEPRINT_CONTEXT_WARN_THRESHOLDS"))
    result = evaluate_payload(payload, thresholds=thresholds)
    print(json.dumps(result, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
