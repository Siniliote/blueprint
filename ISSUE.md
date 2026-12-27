# Problèmes connus et backlog technique

## Backlog

### 1. Ajouter un service worker Messenger dans `compose.yaml`
- **Contexte** : les messages `DomainEvent` sont routés vers le transport Doctrine `async` (`messenger_messages`), mais aucun conteneur n'exécute `bin/console messenger:consume async`.
- **Correction** : ajouter un service `worker` dédié dans `compose.yaml` (ou une tâche Castor `castor messenger:consume`) avant d'ajouter des listeners d'événements asynchrones en production.

### 2. Paginer `GET /api/users` avec `PaginatedView`
- **Contexte** : `DbalUserFinder::findAll()` charge toutes les lignes sans `LIMIT`/`OFFSET`, alors que `App\Shared\Application\Query\PaginatedView` est déjà disponible.
- **Correction** : ajouter les paramètres de requête `page` et `perPage` via `#[MapQueryString]` sur `UserController::list()` et retourner `PaginatedView<UserView>`.
