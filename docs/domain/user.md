# Domaine : User

- **Bounded Context** : `src/User/`
- **Statut** : Exemple (Bounded Context de référence)
- **ADR liés** :
  - [ADR-0001 : Gestion des erreurs API (RFC 9457)](../adr/0001-api-error-handling-rfc-9457.md)
  - [ADR-0002 : Types Doctrine auto-configurés](../adr/0002-doctrine-custom-types-for-value-objects-and-uuids.md)
  - [ADR-0003 : CQRS et Événements de Domaine](../adr/0003-cqrs-and-domain-events-architecture.md)
  - [ADR-0004 : Gestion explicite des erreurs (Result)](../adr/0004-functional-error-handling-result-and-validated-value-objects.md)
  - [ADR-0006 : Conception des listings paginés et recherche multi-critères](../adr/0006-paginated-listings-and-search-architecture.md)
  - [ADR-0007 : Architecture d'autorisation hybride (RBAC et périmètre ReBAC)](../adr/0007-hybrid-authorization-rbac-rebac.md)

## 1. Périmètre

Le Bounded Context `User` gère le cycle de vie des comptes utilisateurs (création, lecture, mise à jour du profil, suppression, liste et recherche paginée). Il ne gère ni l'authentification ni la gestion de mots de passe.

## 2. Agrégats, Value Objects et invariants

| Élément | Type | Règles et invariants vérifiés |
| --- | --- | --- |
| `User` | Agrégat (`users`) | Identifié par `UserId` ; `firstName` et `lastName` sont nettoyés par `trim()`, non vides et limités à 100 caractères (`UserValidation`) ; `email` est unique ; `createdAt` et `updatedAt` sont horodatés en `datetimetz_immutable`. |
| `UserId` | Value Object (`user_id`) | UUID v7 valide généré via `IdGenerator` (`SymfonyUuidGenerator`). |
| `Email` | Value Object (`email`) | Normalisé via `mb_strtolower(mb_trim())`, non vide, 180 caractères maximum, format validé par `FILTER_VALIDATE_EMAIL`. |
| `UserSortField` | Enum | Champs de tri autorisés pour la recherche : `email`, `firstName`, `lastName`, `createdAt`, `updatedAt`. |

Invariants comportementaux :

- `User::updateProfile()` est idempotent : si l'email, le prénom et le nom normalisés sont identiques aux valeurs actuelles, `updatedAt` ne change pas et aucun événement n'est émis.
- `User::markAsDeleted()` enregistre `UserWasDeleted` sur l'agrégat avant sa suppression en base.

## 3. Commandes, requêtes et événements de domaine

### Commandes (`command.bus`, transaction Doctrine)

- `CreateUserCommand` (`CreateUserHandler`) : vérifie l'unicité de l'email, enregistre un nouvel agrégat `User` et le persiste via `UserRepository`.
- `UpdateUserCommand` (`UpdateUserHandler`) : charge l'utilisateur par `UserId`, vérifie l'unicité du nouvel email et met à jour le profil via `User::updateProfile()`.
- `DeleteUserCommand` (`DeleteUserHandler`) : charge l'utilisateur, appelle `User::markAsDeleted()` et le supprime via `UserRepository`.

### Requêtes (`query.bus`, lecture DBAL et listing paginé)

- `ListUsersQuery` (`ListUsersHandler`) : retourne la liste complète sous forme de DTO `UserView[]` via `DbalUserFinder`.
- `GetUserQuery` (`GetUserHandler`) : retourne un `UserView` pour un `UserId` donné, ou lève `UserNotFoundException`.
- `SearchUsersQuery` (`SearchUsersQueryHandler`) : retourne une réponse paginée (`items` de type `UserListItemResponse[]` et `total`) via `UserListProviderInterface` (`DoctrineUserListProvider`), avec filtres, tri et chargement batch des métadonnées via `DbalUserMetadataDataLoader`.

### Événements de domaine (`event.bus`, transport asynchrone post-flush)

- `UserWasRegistered` : émis à la création (`aggregateId`, `email`, `firstName`, `lastName`, `occurredOn`).
- `UserProfileWasUpdated` : émis uniquement lorsqu'au moins un champ du profil change (`aggregateId`, `email`, `firstName`, `lastName`, `occurredOn`).
- `UserWasDeleted` : émis lors de la suppression (`aggregateId`, `occurredOn`).

## 4. Endpoints HTTP et contrats

| Méthode et route | Accès | Entrée / Sortie | Codes HTTP |
| --- | --- | --- | --- |
| `GET /api/users` | Public | Sortie : `UserView[]` | `200` |
| `GET /api/users/{id}` | Public | Paramètre `id` (UUID) ; Sortie : `UserView` | `200`, `400`, `404` |
| `POST /api/users` | Public | Entrée : `CreateUserPayload` (JSON) ; Sortie : `UserView` + en-tête `Location` | `201`, `409`, `422` |
| `PUT /api/users/{id}` | Public | Paramètre `id` (UUID), Entrée : `UpdateUserPayload` (JSON) ; Sortie : `UserView` | `200`, `400`, `404`, `409`, `422` |
| `DELETE /api/users/{id}` | Public | Paramètre `id` (UUID) ; Sortie vide | `204`, `400`, `404` |
| `POST /api/users/search` | `UserPermissionNode::User` (`read`) | Entrée : `SearchUsersPayload` (`query.searchText` max 255, `query.createdFrom`/`createdTo` format ATOM, `page >= 1`, `limit`, `sorting`, `orderBy`) ; Sortie : `{ items: UserListItemResponse[], total: int }` | `200`, `401`, `403`, `422` |

Les schémas complets sont générés depuis le code sur `GET /api/doc.json` (`castor sf nelmio:apidoc:dump --format=json`) et les contrats inter-services sont vérifiés par Pact (`tests/Contract/` avec `POST /_pact/provider-states` en environnement `test`).

## 5. Codes d'erreur RFC 9457

| Code | Slug (`/problems/{slug}`) | Statut HTTP | Condition |
| --- | --- | --- | --- |
| `invalid_user_id` | `invalid-user-id` | `400` | Identifiant utilisateur au format UUID invalide. |
| `user_not_found` | `user-not-found` | `404` | Aucun utilisateur ne correspond à l'identifiant fourni. |
| `user_email_already_exists` | `user-email-already-exists` | `409` | Un utilisateur existe déjà avec cette adresse email. |
| `invalid_email` | `invalid-email` | `422` | Format ou longueur d'adresse email invalide. |

Les erreurs transverses (`validation_failed` `422`, authentification `401`, accès refusé `forbidden` `403`, erreurs serveur `500`) sont documentées dans le catalogue dynamique `GET /problems`.

## 6. Autorisation hybride (RBAC et périmètre email)

Le Bounded Context `User` porte l'implémentation de référence du moteur d'autorisation décrit dans [ADR-0007](../adr/0007-hybrid-authorization-rbac-rebac.md) :

- **Catalogue de droits (`src/User/Domain/Security/`)** : `UserPermissionNode` (enum backed `string` implémentant `PermissionNodeInterface`) et `UserPermissionNodeProvider` (`PermissionNodeProviderInterface`) déclarent les nœuds de permission du contexte.
- **Périmètre ReBAC (`src/User/Domain/Security/`)** :
  - `EmailDomainScope` (`SecurityScopeInterface`) porte le domaine email autorisé côté serveur sur `AuthenticatedSubject::$scopes`.
  - `UserResourceContext` (`ResourceContextInterface`) transporte le contexte email de l'utilisateur cible pour l'évaluation unitaire.
  - `UserEmailDomainPermissionStrategy` (`PermissionStrategyInterface`) traite uniquement `UserResourceContext` et évalue la correspondance de domaine en axe `scope`.
- **Décodage HTTP (`src/User/Infrastructure/Security/`)** : `EmailDomainScopeDecoder` (`SecurityScopeDecoderInterface`) décode l'en-tête `X-Auth-Email-Domain` en `EmailDomainScope` lors de l'authentification par `HeaderApiAuthenticator`.
- **Intégration sur la recherche paginée** :
  - `SearchUsersController` impose l'axe RBAC avec `#[RequirePermission(node: UserPermissionNode::User, action: Action::Read)]`.
  - `SearchUsersQueryHandler` lit `EmailDomainScope` depuis `$query->subject->scopes->get(EmailDomainScope::class)` et transmet la contrainte de domaine au filtrage SQL (`UserQueryBuilder`).
- **Parité mémoire / SQL** : un test d'équivalence PHPUnit applique les mêmes jeux de données à `UserEmailDomainPermissionStrategy` en mémoire et au filtre SQL du listing `User`, puis vérifie que les ensembles d'utilisateurs autorisés sont identiques.

## 7. Cas limites, persistance et rollback

- **Persistance** : table `users` avec contrainte d'unicité sur `email`, index `idx_users_created_at` sur `created_at` et types DBAL personnalisés `user_id` (`UserIdType`) et `email` (`EmailType`).
- **Normalisation** : les comparaisons d'email s'effectuent en minuscules sans espaces périphériques (`Email::normalize()`).
- **Migrations et rollback** : les migrations Doctrine sous `src/Migrations/` doivent rester réversibles (`down()`). Toute suppression ou renommage de colonne sur `users` nécessite une migration en deux temps pour préserver la compatibilité en déploiement continu.
