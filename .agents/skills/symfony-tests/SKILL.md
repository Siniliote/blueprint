---
name: symfony-tests
description: >-
  Writes and runs PHPUnit unit, integration, and functional tests, Pact
  contract tests, WireMock stubs, and Infection mutation tests for this Symfony
  project. Use when reproducing bugs, adding test coverage, updating API
  contracts, or killing surviving mutants.
---

# Symfony Tests and Contracts

This skill creates, updates, and executes the project's test suites under
`tests/` and mock definitions under `mocks/`.

## Test Strategy

1. **Bug fixes**: Write a minimal failing test that reproduces the reported bug
   before production code is changed. Confirm it fails for the expected reason.
2. **Unit tests** (`tests/Unit/`):
   - Test Domain entities, Value Objects (`Result` success and error paths),
     Domain Events, and Application handlers in isolation without booting the
     Symfony kernel.
3. **Integration and Functional tests** (`tests/Integration/`,
   `tests/Functional/`):
   - Extend `KernelTestCase` for services, repositories, Doctrine custom types,
     and Messenger handlers.
   - Extend `WebTestCase` for HTTP endpoints, payload validation, status codes,
     and RFC 9457 `application/problem+json` responses.
   - Use Symfony test helpers from `AGENTS.md`:
     - `$client->loginUser($user)` for authenticated requests.
     - `MessengerAssertionsTrait` and `consumeQueuedMessages()` to verify async
       commands and domain events.
     - `ClockSensitiveTrait::mockTime()` for time-dependent behavior.
     - `#[UseRecord]` when recording and replaying external HTTP exchanges.
4. **Contract tests and Mocks (Pact and WireMock)**:
   - Read `docs/mock-and-contracts.md` before modifying contracts or mocks.
   - Update Pact consumer or provider tests when API payloads, status codes, or
     provider states (`/_pact/provider-states`) change.
   - Update WireMock mappings under `mocks/` when external service stubs
     change.

## Commands (Castor)

Run all test commands through Castor so the isolated Docker and test database
environment is used:

- Full PHPUnit suite: `castor test`
- Targeted PHPUnit file or filter: `castor test -- tests/Unit/...` or
  `castor test -- --filter=<TestName>`
- Pact consumer tests: `castor pact:consumer`
- Pact provider verification: `castor pact:provider`
- WireMock lifecycle: `castor mock:up` / `castor mock:down`
- Mutation testing: `castor infection`

## Verification Before Handoff

1. Confirm all new and existing PHPUnit tests pass with zero skipped or risky
   tests introduced unintentionally.
2. When HTTP or external API contracts changed, run the relevant Pact suite.
3. Do not run `castor infection` on every small edit. Run `castor infection`
   only when explicitly requested or as a final check on critical domain logic,
   and kill surviving mutants by strengthening assertions rather than adding
   redundant tests.
4. Report back to the orchestrator with:
   - Test files created or updated.
   - Exact commands run and pass/fail counts.
   - Surviving mutants or contract discrepancies, if any.
