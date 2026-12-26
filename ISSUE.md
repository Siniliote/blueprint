# Known Issues & Technical Backlog

## Priority

### 1. Raise PHPStan level and add `objectManagerLoader`
- **Context**: `phpstan.dist.neon` is currently at level `6` and `doctrine.objectManagerLoader` is not configured.
- **Fix**: Raise `level` in `phpstan.dist.neon` from `6` to `8` (or `9` / `max`) and configure `objectManagerLoader`.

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
