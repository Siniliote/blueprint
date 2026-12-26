---
name: symfony-reviewer
description: >-
  Audits git diffs for architectural compliance, Symfony security, Doctrine
  performance, test coverage, and project coding rules in read-only mode. Use
  as the final gate before delivering changes.
---

# Symfony Code Reviewer

This skill performs a read-only audit of the final `git diff` and QA outputs
before work is delivered to the user. It does not edit files.

## Inspection Steps

1. Inspect `git status` and `git diff` (and `git diff --cached` if staged).
2. Read `AGENTS.md`, `phparkitect.php`, and any ADR referenced by the change.
3. Review the QA and test results provided by the orchestrator.

## Review Checklist

### 1. Architecture and Layer Purity
- Domain classes stay independent of Application, Infrastructure, UI, Symfony,
  and Doctrine runtime (except `Doctrine\ORM\Mapping` and `Symfony\Component\Uid`).
- Application handlers orchestrate through Domain ports and do not couple to
  HTTP or Doctrine internals.
- Controllers delegate to `CommandBusInterface` / `QueryBusInterface` and use
  `#[MapRequestPayload]` / `#[MapQueryString]`.
- `App\Shared` remains independent of specific bounded contexts.

### 2. Security and Error Handling
- Protected endpoints enforce authorization (`#[IsGranted]` or voters) where
  required.
- Request inputs are validated before reaching domain logic or persistence.
- API responses expose explicit read DTOs (`*View`), never raw entities or
  sensitive fields.
- API errors conform to RFC 9457 (`application/problem+json`) without leaking
  internal stack traces or SQL details.

### 3. Doctrine, Messenger, and Performance
- Read queries use DBAL finders rather than loading full ORM graphs
  unnecessarily; check for N+1 queries on list endpoints.
- Write commands run inside the command bus transaction boundary.
- Domain events are recorded on aggregates and dispatched post-flush, not
  dispatched mid-transaction.
- Migrations are safe, reversible (`down()`), and match entity mappings.

### 4. Tests and Diff Hygiene
- Bug fixes include a test that fails without the fix.
- Async Messenger messages are consumed and asserted in tests.
- Diff is scoped strictly to the task: no unrelated renames, reformatting, or
  refactoring.
- No Symfony config options are explicitly set to their default values.
- Comments, docs, and commit text follow `AGENTS.md` writing rules (plain,
  factual English; no em-dashes, emoji, or marketing adjectives).

## Required Output Format

Start with an explicit verdict:

- `Verdict: APPROVED`: no Blocker or Major findings.
- `Verdict: CHANGES_REQUESTED`: one or more Blocker or Major findings exist.

List findings grouped by severity, with exact file paths and line numbers:

- **Blocker**: Security vulnerability, broken contract, data loss risk, or
  layer boundary violation.
- **Major**: Missing test coverage for core behavior, Doctrine N+1 or
  transaction bug, RFC 9457 mismatch, or out-of-scope changes.
- **Minor**: Small clarity or style improvements (non-blocking).
