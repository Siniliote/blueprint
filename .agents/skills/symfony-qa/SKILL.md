---
name: symfony-qa
description: >-
  Runs and resolves static analysis, coding standards, architecture rules,
  Symfony linters, and Doctrine schema checks via Castor. Use after code
  changes to verify compliance before code review.
---

# Symfony QA and Static Analysis

This skill runs the repository's quality gates via Castor, fixes safe
mechanical issues (code style, straightforward static analysis types), and
reports structural or behavioral failures back to the orchestrator.

## Quality Checks

Separate the fast iteration loop from the full CI loop. Do not run Infection,
`composer-unused`, Xdebug coverage, or Pact on every small edit.

### Fast Loop (Default After Code Changes)

Run `castor qa:fast` (alias `castor qa-fast`) to auto-fix formatting and run
deterministic checks in one pass, or run individual checks in fast-feedback
order:

1. **Coding style** (`.php-cs-fixer.dist.php`):
   - Auto-fix: `castor cs-fix`
   - Check only: `castor cs`
2. **Static analysis** (`phpstan.dist.neon`, level max with Symfony, Doctrine,
   PHPUnit, strict rules, dead-code detector, disallowed calls, and Symplify
   complexity rules):
   - `castor phpstan`
3. **Architectural boundaries** (`phparkitect.php`):
   - `castor arkitect`
4. **Symfony linters and Doctrine schema**:
   - `castor lint` (runs `lint:container`, `lint:yaml`, `lint:twig`, and
     `doctrine:schema:validate`)
5. **Fast PHPUnit run** (no Xdebug coverage):
   - `castor test`
6. **OpenAPI dump check** (only when API routes or payloads changed):
   - `castor sf nelmio:apidoc:dump --no-interaction > /dev/null`

### Full CI Loop (Pre-Merge or Explicit Request Only)

Run `castor qa` (alias `castor qa-ci`) only as the final verification gate
before opening a PR, merging a feature, or when the user explicitly requests
the full suite (includes Xdebug coverage, Pact consumer/provider verification,
Infection mutation testing, and `build/qa/` report generation).

## Fixing vs. Escalating

- **Fix directly**:
  - Formatting violations via `castor cs-fix`.
  - Minor PHPDoc/generic type annotations required by PHPStan that do not alter
    runtime behavior or public contracts.
- **Escalate to the orchestrator** (do not silently work around):
  - `PHPArkitect` boundary violations (require `symfony-developer` or
    `symfony-architect` to move or decouple classes).
  - PHPStan errors revealing logic bugs, missing null checks, or wrong return
    contracts.
  - `doctrine:schema:validate` mismatches requiring a new migration.
  - Failing PHPUnit, Pact, or Infection checks.
  - Never suppress PHPStan errors with `@phpstan-ignore` unless there is a
    documented upstream issue, and never weaken rules in `phpstan.dist.neon` or
    `phparkitect.php`.

## Verification Before Handoff

Report back to the orchestrator with a concise table showing each check
(`cs`, `phpstan`, `arkitect`, `lint`, `test`/`qa`), its status (`PASS` or
`FAIL`), any mechanical fixes applied, and exact error output for failures that
require routing to another agent.
