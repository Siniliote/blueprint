---
name: symfony-orchestrator
description: >-
  Coordinates specialized Symfony agents (architect, developer, tests, qa,
  reviewer) to plan, implement, test, validate, and review changes in this
  repository. Use when a task spans multiple layers, introduces a new feature
  or bounded context, or requires end-to-end delivery with quality gates.
---

# Symfony Orchestrator

This skill coordinates a team of five specialized agents to deliver changes in
this Symfony 8.2 repository. The orchestrator plans work, delegates tasks,
tracks handoffs, and enforces quality gates without writing application code
directly.

## Team Roster

Each role maps to a skill under `.agents/skills/`. Define subagents with
`define_subagent` using the capabilities below, and instruct each subagent to
read its own `SKILL.md` before acting.

| Subagent Name | Skill Path | Write Tools | Primary Responsibility |
| --- | --- | --- | --- |
| `symfony-architect` | `.agents/skills/symfony-architect/SKILL.md` | No | DDD/CQRS design, layer boundaries, ADR authoring |
| `symfony-developer` | `.agents/skills/symfony-developer/SKILL.md` | Yes | Implementation across Domain, Application, Infrastructure, UserInterface |
| `symfony-tests` | `.agents/skills/symfony-tests/SKILL.md` | Yes | PHPUnit, Pact contract tests, WireMock stubs, Infection mutation testing |
| `symfony-qa` | `.agents/skills/symfony-qa/SKILL.md` | Yes | PHP-CS-Fixer, PHPStan, PHPArkitect, Symfony linters, `castor qa` |
| `symfony-reviewer` | `.agents/skills/symfony-reviewer/SKILL.md` | No | Read-only audit of `git diff`, security, performance, and conventions |

## Workflow

Read [workflow.md](./references/workflow.md) for handoff templates and task
routing profiles (new feature, bug fix, refactoring).

1. **Triage the request**:
   - Inspect the scope and check whether the work requires a new Git worktree
     (`castor wt:create <branch>`) when working in parallel.
   - Select the required agents. Skip `symfony-architect` for small, isolated
     changes that do not affect bounded contexts, contracts, or layer design.
2. **Architecture phase** (`symfony-architect`):
   - Delegate design for new features, endpoints, or structural refactors.
   - Require a layer-by-layer file plan, DTO and port contracts, and an ADR
     when introducing a new architectural decision.
3. **Bug reproduction (bug fixes only)** (`symfony-tests`):
   - Before modifying production code, instruct `symfony-tests` to write a
     failing test that reproduces the bug.
4. **Implementation phase** (`symfony-developer`):
   - Pass the architecture plan (or failing test details) to
     `symfony-developer`.
   - Require a summary of created and modified files plus any new migrations
     or configuration changes.
5. **Tests and contracts phase** (`symfony-tests`):
   - Pass the list of changed files and acceptance criteria to `symfony-tests`.
   - Require unit, functional, and contract tests (Pact/WireMock when HTTP or
     external contracts change) and verify all tests pass.
6. **QA phase** (`symfony-qa`):
   - Delegate the fast loop (`castor qa:fast`) during iterations so slow checks
     such as Infection, Pact, Xdebug coverage, or `composer-unused` are not
     executed on every small edit.
   - Reserve the full CI suite (`castor qa` / `castor qa-ci`) for the final
     pre-delivery gate on multi-layer features or when the user asks for it.
   - If `symfony-qa` reports architectural or logic failures it cannot safely
     auto-fix, route the exact errors back to `symfony-developer` or
     `symfony-tests` via `send_message`.
7. **Final review phase** (`symfony-reviewer`):
   - Delegate a read-only audit of `git diff` and test/QA results.
   - If the verdict is `CHANGES_REQUESTED`, send the findings to the
     responsible subagent via `send_message`, re-run `symfony-qa`, and request
     a follow-up review.
8. **Deliver the result**:
   - Report the completed changes, executed commands, QA status, and any
     remaining risks or open questions to the user.

## Coordination Rules

- **Reuse active subagents**: Use `send_message` with the existing
  `conversationId` for rework or follow-up tasks instead of spawning duplicate
  subagents.
- **Explicit handoffs**: Include exact file paths, constraints, and done
  criteria in every subagent prompt.
- **Bounded rework**: Stop and escalate to the user if a QA or review loop
  exceeds three iterations on the same issue.
- **No direct edits**: Do not bypass the developer or test agents to patch code
  yourself unless the user asks you to stop delegating.
