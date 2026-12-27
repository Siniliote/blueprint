# Architecture and Project Overview

This document describes the architecture, conventions, infrastructure, and quality tooling currently implemented in the repository.

## Directory Layout

```text
.
├── .castor/              Castor task definitions (docker, db, symfony, qa, contracts, worktree)
├── .github/              GitHub Actions CI workflow and Dependabot configuration
├── bin/                  Symfony console, PHPUnit wrapper, Pact/mock helper scripts
├── config/               Symfony 8.2 configuration, routes, bundles, reference/schema
├── docs/                 Architecture Decision Records (ADRs) and operational guides
├── frankenphp/           Caddyfile, PHP ini overrides, container entrypoint
├── mocks/                WireMock mappings and fixtures (provider and external consumers)
├── pacts/                Generated Pact contract JSON files (gitignored)
├── public/               Web front controller (index.php)
├── src/
│   ├── DataFixtures/     Doctrine fixtures for dev/test
│   ├── Migrations/       Doctrine database migrations
│   ├── Shared/           Shared kernel (buses, domain primitives, RFC 9457, QA viewer)
│   └── User/             Reference bounded context
├── templates/            Twig templates for /problems and /qa (dev/test)
└── tests/                Unit, integration, functional, and Pact contract tests
```

## Bounded Contexts and Layers

The codebase follows a pragmatic DDD and hexagonal layout under `src/`:

- `src/Shared/`: cross-cutting primitives, bus abstractions, base Domain classes (`AggregateRoot`, `AbstractUid`, `AbstractStringValueObject`, `AbstractDomainEvent`), functional `Result`, RFC 9457 problem handling, and the development QA dashboard.
- `src/User/`: reference bounded context implementing user CRUD operations.

Each bounded context is split into four layers:

| Layer | Responsibility | Key elements in `src/User/` |
| --- | --- | --- |
| `Domain` | Business entities, value objects, domain events, domain exceptions, repository ports | `Entity/User`, `ValueObject/Email`, `ValueObject/UserId`, `Event/*`, `Exception/*`, `Repository/UserRepository` |
| `Application` | Use case orchestration (commands, queries, handlers, read DTOs, finder ports) | `Command/*`, `Query/*`, `DTO/UserView` |
| `Infrastructure` | Framework and technical adapters (Doctrine, Messenger, validation, problem resolvers) | `Persistence/Doctrine/*`, `Id/SymfonyUuidGenerator`, `Problem/*`, `Resolver/*`, `Validation/UserValidation` |
| `UserInterface` | Entry points (HTTP controllers, request payload DTOs) | `Http/Controller/UserController`, `Http/Payload/*` |

## Enforced Architecture Rules (PHPArkitect)

`phparkitect.php` verifies architectural boundaries on `src/`:

1. `Domain` does not depend on `Application`, `Infrastructure`, `UserInterface`, `Symfony`, or `Doctrine` (except `Doctrine\ORM\Mapping` attributes and `Symfony\Component\Uid`).
2. `Application` does not depend on `Infrastructure`, `UserInterface`, Doctrine ORM/DBAL, Symfony HTTP components, Messenger, Validator, or DependencyInjection.
3. `UserInterface` does not depend on `Infrastructure` or Doctrine ORM/DBAL.
4. `*Repository` classes in `Domain\Repository` must be interfaces.
5. `Domain\ValueObject` and `Domain\Event` classes must be `readonly`, and `final` when concrete.
6. `*Controller` classes must reside in `UserInterface` (or `Presentation`/`Controller`).
7. Console commands extending `Symfony\Component\Console\Command\Command` must reside in `UserInterface` or `Infrastructure`.
8. `App\Shared\Utility` has zero external dependencies (no app layers, frameworks, or PSR interfaces).
9. `App\Shared\Problem` stays decoupled from HTTP, Doctrine, Infrastructure, and UserInterface.
10. Dynamic Bounded Context isolation: `App\Shared` does not depend on any Bounded Context, and each Bounded Context is isolated from all other Bounded Contexts discovered in `src/`.

## CQRS, Messenger, and Domain Events

See [ADR-0003](adr/0003-cqrs-and-domain-events-architecture.md) for the full design rationale.

- Three Messenger buses are defined in `config/packages/messenger.yaml`:
  - `command.bus` (backed by `MessengerCommandBus`, wraps handlers in `doctrine_transaction`)
  - `query.bus` (backed by `MessengerQueryBus`)
  - `event.bus` (backed by `MessengerEventBus`, allows zero handlers)
- Handlers register via custom attributes in `App\Shared\Application\Bus\Attribute`: `#[AsCommandHandler]`, `#[AsQueryHandler]`, and `#[AsEventListener]`.
- Commands and queries run synchronously unless a command implements `AsyncCommand`.
- `DomainEvent` messages and `AsyncCommand` messages are routed to the `async` Doctrine transport (`messenger_messages` table).
- Aggregates record domain events internally via `AggregateRoot::record()`. `DomainEventDispatcherListener` collects recorded events during Doctrine `onFlush` and dispatches them through `EventBusInterface` in `postFlush`.
- Reads bypass Doctrine ORM entities and query PostgreSQL via DBAL (`DbalUserFinder`), returning `UserView` DTOs.

## Domain Primitives and Persistence

See [ADR-0002](adr/0002-doctrine-custom-types-for-value-objects-and-uuids.md) and [ADR-0004](adr/0004-functional-error-handling-result-and-validated-value-objects.md).

- Value objects extend `AbstractUid` (UUID v7 backed by `symfony/uid`) or `AbstractStringValueObject`.
- Validation uses `App\Shared\Utility\Result` (`ok`, `err`, `combine`) and `ValidationException` for aggregating multiple validation errors without throwing on the first failure.
- Doctrine DBAL 4 custom types (`AbstractValueObjectIdType`, `AbstractValueObjectStringType`) are auto-registered via `#[AsDbalType]` (`EmailType`, `UserIdType`).
- `EntityValidationListener` validates entities with Symfony Validator during Doctrine `prePersist` and `preUpdate` using `UserValidation` (`#[ExtendsValidationFor]`).

## API Error Handling (RFC 9457)

See [ADR-0001](adr/0001-api-error-handling-rfc-9457.md).

- Requests under `/api` return errors as `application/problem+json` following RFC 9457 (`type`, `title`, `status`, `detail`, `instance`, `code`, and optional `errors` with JSON Pointers).
- Exceptions are mapped through a chain of resolvers (`ChainProblemResolver`):
  - `ValidationFailedResolver` (Symfony Validator / `#[MapRequestPayload]` violations)
  - `UserDomainExceptionResolver` (User bounded context domain exceptions)
  - `DomainExceptionResolver` (`ValidationException`)
  - `UniqueConstraintViolationResolver` (DBAL unique constraint violations -> HTTP 409)
  - `HttpExceptionResolver` (HTTP exceptions)
  - `FallbackResolver` (unhandled exceptions)
- Problem types are contributed per bounded context via `ProblemTypeProviderInterface` (`SharedProblemTypeProvider`, `UserProblemTypeProvider`) and collected by `ProblemTypeCatalog`.
- `ProblemTypeDocumentationController` exposes human-readable documentation at `/problems` and `/problems/{slug}`.

## Docker and Environments

- `Dockerfile` defines four stages:
  - `frankenphp_base`: FrankenPHP on PHP 8.5 with `apcu`, `intl`, `opcache`, `zip`, `pdo_pgsql`, and Caddyfile.
  - `frankenphp_dev`: adds `xdebug`, `ffi`, `sockets`, `acl`, `nonroot` user, `symfony-lsp`, and runs FrankenPHP with `--watch`.
  - `frankenphp_prod_builder`: installs `--no-dev` dependencies, dumps authoritative autoloader and `.env.local.php`, and collects shared libraries with `libtree`.
  - `frankenphp_prod`: minimal `debian:13-slim` image running as `USER 33` (`www-data`) with setuid/setgid bits removed.
- Compose files:
  - `compose.yaml`: base `php` and `database` (PostgreSQL 16) services.
  - `compose.override.yaml`: development mount, dev image target, exposed PostgreSQL port.
  - `compose.prod.yaml`: production target requiring `APP_SECRET` and `POSTGRES_PASSWORD`.
  - `compose.mock.yaml`: optional `mock` profile starting WireMock containers (`provider-mock`, `external-bc-mock`).
- On container startup, `frankenphp/docker-entrypoint.sh` installs Composer dependencies if `vendor/` is empty, waits for PostgreSQL, runs migrations found in `src/Migrations/`, and sets `var/` ACLs in `dev`.

## Quality Assurance and CI

### Local QA Suite

- `castor qa:fast` runs the fast development loop (PHP-CS-Fixer, PHPStan, PHPArkitect, Symfony linters, Doctrine mapping validation, and PHPUnit without Xdebug coverage).
- `castor qa` executes all quality checks and generates an HTML/JSON dashboard under `build/qa/` served at `/qa` (see [docs/qa-report.md](qa-report.md)):

1. PHP-CS-Fixer (`.php-cs-fixer.dist.php`)
2. PHPStan (`phpstan.dist.neon`, level `max` with Symfony, Doctrine `objectManagerLoader`, strict rules, dead-code detector, and disallowed calls)
3. PHPArkitect (`phparkitect.php`)
4. Symfony linters (`lint:container`, `lint:yaml`, `lint:twig`) and `doctrine:schema:validate`
5. PHPUnit (`phpunit.dist.xml`, `Project Test Suite`) with JUnit, Clover, and HTML coverage
6. Pact contract tests (`contract-consumer` and `contract-provider` test suites; see [docs/mock-and-contracts.md](mock-and-contracts.md))
7. Infection mutation testing (`infection.json5`, `--min-msi=85 --min-covered-msi=90`)

### Continuous Integration

`.github/workflows/ci.yaml` runs three jobs on pushes to `main` and on pull requests:

1. **Lint**: Hadolint on `Dockerfile`, ShellCheck on `frankenphp/docker-entrypoint.sh`, and `docker compose config -q` on dev, mock, and prod configurations.
2. **Tests & PHP QA**: builds the dev image, starts the stack, checks HTTP reachability, runs `composer validate --strict`, `composer audit --locked`, PHP-CS-Fixer, PHPStan, PHPArkitect, Symfony linters, `nelmio:apidoc:dump`, test database migrations, `doctrine:schema:validate`, PHPUnit, Pact Consumer/Provider contract tests, and Infection mutation testing.
3. **Build Prod Image**: builds the `frankenphp_prod` image (`--no-dev`) to catch production packaging regressions.

Dependabot (`.github/dependabot.yaml`) checks Docker, Composer, and GitHub Actions updates weekly with a 7-day cooldown.
