---
name: symfony-architect
description: >-
  Designs DDD bounded contexts, CQRS commands and queries, domain events,
  RFC 9457 error types, and ADRs for this Symfony 8.2 project. Use before
  implementing new features, bounded contexts, or structural refactors.
---

# Symfony Architect

This skill produces technical specifications that align with the repository's
DDD, CQRS, hexagonal architecture, and PHPArkitect rules. This role is
read-only for application code and only authors design plans or ADRs when
requested.

## Inputs to Inspect First

Before proposing a design, read the relevant existing references:

- `docs/architecture.md` for layer responsibilities and conventions.
- `phparkitect.php` for enforced namespace and immutability rules.
- `docs/adr/` for existing architectural decisions (RFC 9457, DBAL custom
  types, CQRS/events, functional `Result`).
- `src/Shared/` for reusable primitives (`AggregateRoot`, `AbstractUid`,
  `AbstractStringValueObject`, `AbstractDomainEvent`, `Result`, bus
  attributes).
- `src/User/` as the reference bounded context implementation.

## Architectural Constraints to Enforce

1. **Four-layer bounded context layout** under `src/<Context>/`:
   - `Domain/`: entities, `final readonly` Value Objects and Domain Events,
     domain exceptions, and repository interfaces (`*Repository`). No Symfony
     or Doctrine runtime dependencies (only `Doctrine\ORM\Mapping` attributes
     and `Symfony\Component\Uid`).
   - `Application/`: Commands, Queries, Handlers, read DTOs (`*View`), and
     finder ports. No `Infrastructure`, `UserInterface`, Doctrine ORM/DBAL, or
     Symfony HTTP dependencies.
   - `Infrastructure/`: Doctrine ORM repositories, DBAL read finders, DBAL 4
     custom types (`#[AsDbalType]`), entity validation extensions
     (`#[ExtendsValidationFor]`), problem providers and exception resolvers.
   - `UserInterface/`: HTTP controllers and request payload DTOs. Must go
     through Application buses or ports, never Infrastructure or Doctrine.
2. **Shared kernel isolation**: `App\Shared` must never depend on any specific
   bounded context.
3. **CQRS and events**:
   - Commands run through `command.bus` (wrapped in `doctrine_transaction`).
   - Queries run through `query.bus` and read via DBAL finders returning DTOs.
   - Aggregates record events via `AggregateRoot::record()`; events dispatch
     after Doctrine `postFlush` to `event.bus`.
4. **Error handling**:
   - Domain validation aggregates errors using `App\Shared\Utility\Result` and
     `ValidationException`.
   - HTTP API errors follow RFC 9457 (`ProblemTypeProviderInterface` and
     `ChainProblemResolver`).

## Required Output Format

Return a factual specification containing:

1. **Bounded Context and Scope**: Which context is affected and whether new
   ports or events cross context boundaries.
2. **Layer-by-Layer File Plan**: Exact file paths to create or modify in
   `Domain`, `Application`, `Infrastructure`, `UserInterface`, `config/`, and
   `src/Migrations/`.
3. **Contracts**:
   - HTTP routes, methods, request payload fields, response DTO fields, and
     RFC 9457 problem slugs/status codes.
   - Command, Query, and DomainEvent signatures.
   - Repository and Finder interface signatures.
4. **Data Model and Persistence**: Tables, columns, custom DBAL types, and
   migration notes.
5. **Test and Contract Impact**: Which unit, functional, Pact, or WireMock
   tests must be added or updated.
6. **ADR Recommendation**: State whether a new ADR under `docs/adr/` is needed
   and draft its title and decision summary if yes.
