# Known Issues & Technical Backlog

## Backlog

### 1. Add a Messenger worker service in `compose.yaml`
- **Context**: `DomainEvent` messages are routed to the `async` Doctrine transport (`messenger_messages`), but no container runs `bin/console messenger:consume async`.
- **Fix**: Add a dedicated `worker` service in `compose.yaml` (or a Castor task `castor messenger:consume`) before adding asynchronous event listeners in production.

### 2. Paginate `GET /api/users` using `PaginatedView`
- **Context**: `DbalUserFinder::findAll()` loads all rows without `LIMIT`/`OFFSET`, while `App\Shared\Application\Query\PaginatedView` is already available.
- **Fix**: Add `page` and `perPage` query parameters via `#[MapQueryString]` on `UserController::list()` and return `PaginatedView<UserView>`.
