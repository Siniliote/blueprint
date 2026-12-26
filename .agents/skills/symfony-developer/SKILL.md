---
name: symfony-developer
description: >-
  Implements Symfony 8.2 and PHP 8.5 features across Domain, Application,
  Infrastructure, and UserInterface layers following this project's DDD, CQRS,
  Doctrine, and RFC 9457 conventions. Use when writing or modifying PHP code,
  Symfony configuration, Doctrine migrations, or API endpoints.
---

# Symfony Developer

This skill implements production code in `src/`, `config/`, and `templates/`
according to the architecture plan and repository rules in `AGENTS.md`.

## Preparation

1. Read the orchestrator's task prompt and architecture plan.
2. Inspect `src/User/` and `src/Shared/` to match existing patterns rather than
   inventing new conventions.
3. Check `composer.json` and `symfony.lock` before assuming a package is
   installed. Prefer existing Symfony components over new third-party packages.
4. When configuring Symfony bundles or components, read `config/reference.php`
   instead of guessing option names, and never set an option to its default
   value.

## Implementation Rules by Layer

### Domain (`src/<Context>/Domain/`)

- Keep `Domain` pure: only `Doctrine\ORM\Mapping` attributes and
  `Symfony\Component\Uid` are allowed from framework/ORM namespaces.
- Make concrete Value Objects and Domain Events `final readonly`.
- Extend `AbstractUid` for UUID v7 identifiers and `AbstractStringValueObject`
  for string value objects.
- Use `App\Shared\Utility\Result` (`ok`, `err`, `combine`) for multi-error
  domain validation.
- Record domain events on aggregates with `AggregateRoot::record()`.
- Define repository ports as interfaces named `*Repository` under
  `Domain/Repository/`.

### Application (`src/<Context>/Application/`)

- Register handlers with custom attributes from
  `App\Shared\Application\Bus\Attribute`: `#[AsCommandHandler]`,
  `#[AsQueryHandler]`, and `#[AsEventListener]`.
- Keep handlers free of HTTP, Doctrine ORM/DBAL, and Infrastructure types.
- Implement `AsyncCommand` only when asynchronous execution via the Doctrine
  Messenger transport is required.
- Return read DTOs (`*View`) from Query handlers using finder ports.

### Infrastructure (`src/<Context>/Infrastructure/`)

- Implement Domain repository interfaces with Doctrine ORM and Query finder
  ports with Doctrine DBAL.
- Register custom Doctrine DBAL 4 types using `#[AsDbalType]` extending
  `AbstractValueObjectIdType` or `AbstractValueObjectStringType`.
- Register entity validation rules with `#[ExtendsValidationFor]`.
- Contribute RFC 9457 problem types via `ProblemTypeProviderInterface` and map
  bounded-context exceptions with a resolver plugged into
  `ChainProblemResolver`.
- Generate and review Doctrine migrations when entity mappings change.

### UserInterface (`src/<Context>/UserInterface/`)

- Place HTTP controllers under `UserInterface/Http/Controller/`.
- Use PHP attributes (`#[Route]`, `#[IsGranted]`, `#[MapRequestPayload]`,
  `#[MapQueryString]`) instead of manual `json_decode()` or YAML routing.
- Document endpoints with OpenAPI attributes (`NelmioApiDocBundle`) so
  `GET /api/doc.json` stays accurate.
- Dispatch work through `CommandBusInterface` and `QueryBusInterface`; never
  inject repositories or Doctrine services directly into controllers.

## Symfony 8.2 Configuration and CLI

- Configure components at their own root key (`messenger:`, `cache:`,
  `validation:`), not under `framework:`.
- Run Symfony and database commands through Castor so worktree and Docker
  isolation are respected:
  - `castor sf debug:autowiring <keyword>`
  - `castor sf debug:router`
  - `castor sf doctrine:migrations:diff --no-interaction`
  - `castor migrate`

## Verification Before Handoff

1. Confirm `git status` and `git diff` contain only changes required for the
   task.
2. Run a quick sanity check on touched commands or routes (`castor sf lint:container`)
   when configuration changed.
3. Report back to the orchestrator with:
   - List of created and modified files.
   - New routes, Messenger messages, migrations, or RFC 9457 problem types.
   - Any assumptions or follow-up items for `symfony-tests` and `symfony-qa`.
