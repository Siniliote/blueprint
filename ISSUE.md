# Known Issues & Technical Backlog

## Priority

### 1. Move `symfony/twig-bundle` to `require` (or remove HTML `/problems` routes)
- **Context**: `ProblemTypeDocumentationController` (`GET /problems` and `GET /problems/{slug}`) renders Twig templates, but `symfony/twig-bundle` is currently installed only via `require-dev` (`symfony/profiler-pack`).
- **Impact**: In production builds (`composer install --no-dev`), `/problems` routes will fail because Twig is not installed.
- **Fix**: Run `castor composer require symfony/twig-bundle` if HTML documentation pages are kept in production, or remove `ProblemTypeDocumentationController` and `templates/problem/` if the application is a JSON-only API.

### 2. Enable full QA suite in GitHub Actions CI and raise PHPStan level
- **Context**: `.github/workflows/ci.yaml` still has PHPUnit and Doctrine checks commented out and does not run PHP-CS-Fixer, PHPStan, or PHPArkitect. `phpstan.dist.neon` is currently at level `6`.
- **Impact**: Regressions in typing, coding standards, DDD boundaries, or tests are not caught automatically on pull requests.
- **Fix**:
  - Add steps in `.github/workflows/ci.yaml` to run `vendor/bin/php-cs-fixer check --diff`, `vendor/bin/phpstan analyse`, `vendor/bin/phparkitect check`, Symfony linters, Doctrine schema validation, and `bin/phpunit`.
  - Raise `level` in `phpstan.dist.neon` from `6` to `8` (or `9` / `max`).

## Secondary Backlog

### 3. Add a Messenger worker service in `compose.yaml`
- **Context**: `DomainEvent` messages are routed to the `async` Doctrine transport (`messenger_messages`), but no container runs `bin/console messenger:consume async`.
- **Fix**: Add a dedicated `worker` service in `compose.yaml` (or a Castor task `castor messenger:consume`) before adding asynchronous event listeners in production.

### 4. Paginate `GET /api/users` using `PaginatedView`
- **Context**: `DbalUserFinder::findAll()` loads all rows without `LIMIT`/`OFFSET`, while `App\Shared\Application\Query\PaginatedView` is already available.
- **Fix**: Add `page` and `perPage` query parameters via `#[MapQueryString]` on `UserController::list()` and return `PaginatedView<UserView>`.

### 5. Add `fromPersistence()` on `AbstractStringValueObject`
- **Context**: `AbstractValueObjectStringType::convertToPHPValue()` calls `create()` (full business validation). Tightening validation rules later could break ORM hydration of legacy rows.
- **Fix**: Introduce `fromPersistence(string $value): static` on `AbstractStringValueObject` for Doctrine hydration when legacy data compatibility becomes necessary.
