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

Run checks in fast-feedback order, then run the consolidated suite when
needed:

1. **Coding style** (`.php-cs-fixer.dist.php`):
   - Check: `castor cs`
   - Auto-fix: `castor cs-fix`
2. **Static analysis** (`phpstan.dist.neon`, level 6 with Symfony and Doctrine
   extensions):
   - `castor phpstan`
3. **Architectural boundaries** (`phparkitect.php`):
   - `castor arkitect`
4. **Symfony linters and Doctrine schema**:
   - `castor lint` (runs `lint:container`, `lint:yaml`, `lint:twig`, and
     `doctrine:schema:validate`)
5. **OpenAPI dump check** (when API routes or payloads changed):
   - `castor sf nelmio:apidoc:dump --no-interaction > /dev/null`
6. **Full QA pipeline** (final verification before review):
   - `castor qa`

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
