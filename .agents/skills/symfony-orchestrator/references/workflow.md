# Orchestration Workflow Reference

This reference defines routing profiles and handoff formats for
`symfony-orchestrator`.

## Routing Profiles

### New Feature or Bounded Context

1. `symfony-architect`: Produce layer-by-layer specification and ADR if needed.
2. `symfony-developer`: Implement Domain, Application, Infrastructure, and
   UserInterface files.
3. `symfony-tests`: Write unit, functional, and Pact/WireMock tests; run
   `castor test` (reserve `castor infection` for critical domain logic at the
   end of the feature or when explicitly requested).
4. `symfony-qa`: Run `castor qa:fast` during iterations; run the full CI loop
   (`castor qa` / `castor qa-ci`) once before final review when requested or
   before merge.
5. `symfony-reviewer`: Audit final `git diff` and issue verdict.

### Bug Fix

1. `symfony-tests`: Write a minimal failing test reproducing the bug.
2. `symfony-developer`: Implement the minimal fix without unrelated changes.
3. `symfony-tests`: Confirm the reproduction test and full suite pass.
4. `symfony-qa`: Run `castor qa:fast` (do not run Infection or `composer-unused`
   for isolated fixes).
5. `symfony-reviewer`: Audit the fix and reproduction test.

### Refactoring

1. `symfony-architect` (if boundaries change): Confirm target structure against
   `phparkitect.php`.
2. `symfony-tests`: Confirm baseline tests pass before edits.
3. `symfony-developer`: Apply the refactoring in small, focused edits.
4. `symfony-qa`: Run `castor qa:fast` to verify formatting, static analysis,
   architecture rules, linters, and tests.
5. `symfony-reviewer`: Audit for behavior preservation and diff cleanliness.

## Subagent System Prompt Template

When calling `define_subagent`, use a concise system prompt pointing to the
role's skill:

```text
You are the <Role Name> for this Symfony 8.2 repository.
Before taking any action, read `.agents/skills/<skill-name>/SKILL.md` and follow
its instructions strictly. Also respect the repository rules in `AGENTS.md`.
Report back to the orchestrator with a concise, factual summary of your work,
changed files, executed commands, and any blockers.
```

## Handoff Checklist

Include these four sections in every task prompt sent to a subagent:

1. **Objective**: Single sentence describing what the subagent owns.
2. **Context**: Relevant file paths, ADRs, and upstream outputs (architecture
   spec, diff summary, or error logs).
3. **Constraints**: Layer boundaries, non-goals, and commands to use (`castor`).
4. **Done Criteria**: Exact artifacts, passing commands, or verdict format
   expected in the reply.
