# Blueprint

Symfony 8.2 API blueprint running on PHP 8.5, FrankenPHP (worker mode), and PostgreSQL 16.

The project provides a DDD and CQRS reference structure with a sample `User` bounded context, RFC 9457 error handling, a full QA pipeline, isolated WireMock mocks, Pact contract testing, and parallel Git worktree support.

## Stack

- **Runtime**: PHP 8.5, Symfony 8.2, FrankenPHP (Caddy + worker mode), PostgreSQL 16
- **Persistence**: Doctrine ORM 3, Doctrine DBAL 4 custom types, Doctrine Migrations 4
- **Messaging**: Symfony Messenger (command, query, and event buses)
- **Task runner**: [Castor](https://castor.jolicode.com/) (`.castor/`)
- **Quality**: PHPUnit 13, PHPStan, PHP-CS-Fixer, PHPArkitect, Infection, Symfony linters
- **Mocks and contracts**: WireMock (`compose.mock.yaml`, `Dockerfile.mock`) and Pact PHP (`pact-foundation/pact-php`)
- **Production image**: Multi-stage rootless `debian:13-slim` image (`USER 33`, `frankenphp_prod` target)

## Prerequisites

- [Docker Engine](https://docs.docker.com/engine/) and Docker Compose v2.10+
- [Castor](https://castor.jolicode.com/getting-started/installation/) (optional, recommended for local tasks)

## Getting Started

With Castor:

```console
castor start
```

Or with Docker Compose directly:

```console
docker compose build --pull
docker compose up --detach --wait
```

Once the stack is up:

1. Open `https://localhost/api/users` (or trust the local Caddy certificate using [docs/tls.md](docs/tls.md)).
2. Load sample fixtures if needed with `castor fixtures`.
3. Stop the containers with `castor down` (or `docker compose down --remove-orphans`).

## HTTP Endpoints

| Path | Environments | Description |
| --- | --- | --- |
| `GET /api/users` | all | List users |
| `POST /api/users` | all | Create a user |
| `GET /api/users/{id}` | all | Get a user by UUID |
| `PUT /api/users/{id}` | all | Update a user |
| `DELETE /api/users/{id}` | all | Delete a user |
| `GET /api/doc.json` | `dev`, `test` | OpenAPI JSON specification (NelmioApiDocBundle) |
| `GET /problems` | `dev`, `test` | HTML catalog of RFC 9457 problem types |
| `GET /problems/{slug}` | `dev`, `test` | HTML documentation for a specific problem type |
| `GET /qa` | `dev`, `test` | HTML QA report dashboard (last 5 runs) |
| `GET /qa.json` | `dev`, `test` | JSON QA report and history |
| `GET /qa/coverage/` | `dev`, `test` | PHPUnit HTML coverage report |
| `GET /qa/infection` | `dev`, `test` | Infection HTML mutation testing report |
| `POST /_pact/provider-states` | `test` | Pact provider state setup endpoint |

## Common Commands (Castor)

Run `castor list` to see all available tasks.

| Command | Description |
| --- | --- |
| `castor start` | Build and start the development Docker stack |
| `castor up` / `castor down` | Start or stop and remove containers |
| `castor bash` | Open an interactive shell inside the `php` container |
| `castor sf <args>` | Run a Symfony console command (`bin/console`) |
| `castor composer <args>` | Run a Composer command inside the `php` container |
| `castor migrate` | Run Doctrine migrations |
| `castor fixtures` | Load Doctrine fixtures |
| `castor db-reset` | Drop, recreate, migrate, and load fixtures |
| `castor qa` | Run the full QA suite and generate the `/qa` report |
| `castor test` | Run PHPUnit (`Project Test Suite`) |
| `castor phpstan` | Run PHPStan static analysis |
| `castor cs` / `castor cs-fix` | Check or fix code style with PHP-CS-Fixer |
| `castor arkitect` | Check architectural boundaries with PHPArkitect |
| `castor lint` | Run Symfony linters and Doctrine schema validation |
| `castor infection` | Run Infection mutation testing |
| `castor mock:up` / `castor mock:down` | Start or stop the WireMock isolated mock services |
| `castor pact:consumer` / `castor pact:provider` | Run Pact consumer or provider contract tests |
| `castor worktree:create <branch>` | Create an isolated Git worktree with its own Docker stack and ports |

## Production Build

The `compose.prod.yaml` override targets the `frankenphp_prod` stage in `Dockerfile` (rootless `debian:13-slim`, `--no-dev` dependencies, compiled `.env.local.php`, authoritative classmap).

Production requires explicit `APP_SECRET` and `POSTGRES_PASSWORD` values:

```console
APP_SECRET=<secret> POSTGRES_PASSWORD=<password> docker compose -f compose.yaml -f compose.prod.yaml up --build --detach --wait
```

## Documentation

### Architecture and Design Decisions

- [Architecture and Project Overview](docs/architecture.md)
- [ADR-0001: API Error Handling (RFC 9457)](docs/adr/0001-api-error-handling-rfc-9457.md)
- [ADR-0002: Doctrine DBAL 4 Custom Types for Value Objects and UUIDs](docs/adr/0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0003: CQRS and Domain Events Architecture](docs/adr/0003-cqrs-and-domain-events-architecture.md)
- [ADR-0004: Functional Error Handling (Result) and Validated Value Objects](docs/adr/0004-functional-error-handling-result-and-validated-value-objects.md)

### Tooling and Operations

- [QA Report Tool](docs/qa-report.md)
- [Isolated Mocks (WireMock) and Contract Testing (Pact)](docs/mock-and-contracts.md)
- [Running Multiple Git Worktrees](docs/worktrees.md)
- [TLS Certificates](docs/tls.md)
- [Debugging with Xdebug](docs/xdebug.md)
- [Known Issues and Technical Backlog](ISSUE.md)

## License

This project is released under the [MIT License](LICENSE).
