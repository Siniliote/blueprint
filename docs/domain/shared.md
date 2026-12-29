# Domaine : Shared

- **Bounded Context** : `src/Shared/` (Shared Kernel)
- **Statut** : Actif
- **ADR liés** :
  - [ADR-0001 : Gestion des erreurs API (RFC 9457)](../adr/0001-api-error-handling-rfc-9457.md)
  - [ADR-0002 : Types Doctrine DBAL 4 auto-configurés](../adr/0002-doctrine-custom-types-for-value-objects-and-uuids.md)
  - [ADR-0003 : CQRS et Événements de Domaine](../adr/0003-cqrs-and-domain-events-architecture.md)
  - [ADR-0004 : Gestion explicite des erreurs (Result)](../adr/0004-functional-error-handling-result-and-validated-value-objects.md)
  - [ADR-0005 : Documentation continue Docs-as-Code](../adr/0005-documentation-continue-docs-as-code.md)
  - [ADR-0006 : Listings paginés et recherche multi-critères](../adr/0006-paginated-listings-and-search-architecture.md)
  - [ADR-0007 : Autorisation hybride (RBAC et périmètre ReBAC)](../adr/0007-hybrid-authorization-rbac-rebac.md)
  - [ADR-0008 : Figeage par snapshot du référentiel de questions](../adr/0008-question-catalog-snapshot-freezing.md)
  - [ADR-0009 : Création d'entretien et accès collaborateur protégé](../adr/0009-interview-creation-and-protected-collaborator-access.md)

## 1. Périmètre

Le noyau partagé `Shared` fournit les primitives transverses réutilisées par tous les Bounded Contexts : classes de base domaine, type fonctionnel `Result`, contrats et adaptateurs CQRS, pagination et recherche, moteur d'autorisation hybride RBAC / ReBAC, gestion des erreurs API au format RFC 9457 et outils HTTP de développement (`/problems`, `/qa`).

`Shared` ne contient aucune règle métier spécifique à un domaine fonctionnel. Conformément à `phparkitect.php`, `App\Shared` ne dépend d'aucun autre Bounded Context.

## 2. Primitives domaine, Value Objects et invariants

| Élément | Type | Règles et invariants vérifiés |
| --- | --- | --- |
| `AggregateRoot` | Classe abstraite | Enregistre les événements de domaine via `raise()`, expose `hasRecordedDomainEvents()`, vide la file à la lecture avec `pullDomainEvents()` et permet la purge via `eraseRecordedDomainEvents()`. |
| `AbstractDomainEvent` | Classe abstraite `readonly` | Implémente `DomainEvent` ; transporte un `EventId`, un `AggregateRootId` et un horodatage `occurredOn` (`DateTimeImmutable`). |
| `AbstractUid` | Value Object abstrait `readonly` | Encapsule un UUID Symfony (`generate()` produit un UUID v7). `create()` retourne un `Result`, `fromString()` lève `DomainException` si la chaîne est invalide. |
| `AbstractStringValueObject` | Value Object abstrait `readonly` | Normalise la chaîne par `trim()` (surchargeable) et exécute `assertValid()`. `fromPersistence()` réhydrate une valeur issue du stockage sans rejouer la validation métier. |
| `ValidationException` | Exception domaine | Agrège un tableau associatif `champ => message` (`fromErrors()`). |
| `Result` | Utilitaire `readonly` | Type somme `success()` / `failure()` sans dépendance externe. `combine()` collecte toutes les erreurs d'un tableau de `Result` avant d'échouer (Notification Pattern). |
| `Page` | Value Object `readonly` | Force `number >= 1` et borne `limit` entre `MIN_LIMIT` (`1`) et `MAX_LIMIT` (`100`), avec `DEFAULT_LIMIT = 20` et calcul d'`offset()`. |
| `Sort` et `SortDirection` | Value Object / Enum | Associe un champ issu d'un `BackedEnum` à `SortDirection::ASC` ou `DESC`. `Sort::fromScalars()` applique `ASC` par défaut et rejette tout champ ou direction inconnu. |
| `PaginatedResult` / `PaginatedResponse` | DTO génériques | Transportent `items`, `total` (et `page` pour `PaginatedResult`) dans les listings paginés ; complétés par `DataLoaderInterface` pour le chargement par lots. |

`EnumValuesTrait` (`src/Shared/Utility/`) complète les énumérations backed en exposant leurs valeurs scalaires.

### Published Language de trame de questions (`src/Shared/Application/QuestionTemplate/`)

Pour permettre à `Interview` de figer une trame active sans dépendre de `QuestionCatalog`, `Shared` expose un contrat Published Language immuable :

- `ActiveQuestionTemplateProviderInterface::captureForProfile(ActiveTemplateProfile): FrozenRoleTemplate` (implémenté par `DbalActiveQuestionTemplateProvider` dans `QuestionCatalog`) ;
- `ActiveTemplateProfile` (`BACK`, `FRONT`), `FrozenRoleTemplate` (`profile`, `capturedAt`, `questions`, `totalQuestions()`) et `FrozenTemplateQuestion` (`questionId`, `themeId`, `themeName`, `themeDisplayOrder`, `label`, `roleTarget`, `required`, `displayOrder`).

## 3. Bus CQRS et événements de domaine

### Contrats et attributs (`src/Shared/Application/Bus/`)

- `CommandBusInterface::dispatch(Command)` et attribut `#[AsCommandHandler]` sur le bus `command.bus`.
- `QueryBusInterface::ask(Query<TResult>)` et attribut `#[AsQueryHandler]` sur le bus `query.bus`.
- `EventBusInterface::dispatch(DomainEvent)` et attribut `#[AsEventListener]` sur le bus `event.bus`.
- `AsyncCommand` : marqueur routant une commande vers le transport asynchrone.

### Adaptateurs Messenger (`config/packages/messenger.yaml`)

- `command.bus` encapsule l'exécution dans le middleware `doctrine_transaction`.
- `query.bus` exécute les requêtes en synchrone sans transaction.
- `event.bus` utilise `allow_no_handlers` pour tolérer un événement sans abonné actif.
- `MessengerCommandBus`, `MessengerQueryBus` et `MessengerEventBus` déballent `HandlerFailedException` lorsqu'une seule exception est encapsulée afin d'exposer l'exception métier d'origine. Lorsqu'un événement déclenche plusieurs échecs simultanés, `MessengerEventBus` conserve l'exception agrégée.
- Les messages implémentant `AsyncCommand` ou `DomainEvent` sont routés vers le transport `async` (`MESSENGER_TRANSPORT_DSN`, `in-memory://` en environnement `test`), avec `failed_default` comme transport d'échec.

### Listeners Doctrine (`src/Shared/Infrastructure/Doctrine/`)

- `DomainEventDispatcherListener` : collecte sur `onFlush` les instances d'`AggregateRoot` présentes dans les insertions, mises à jour, suppressions et l'identity map, puis appelle `pullDomainEvents()` et dispatche chaque événement sur `EventBusInterface` lors du `postFlush`. Implémente `ResetInterface` et vide son état sur `onClear` et `reset()`.
- `EntityValidationListener` : valide toute entité avec Symfony Validator lors des événements `prePersist` et `preUpdate`, et lève `ValidationFailedException` dès qu'une violation est détectée.

## 4. Autorisation hybride (RBAC et ReBAC)

### Modèle domaine et moteur de décision (`src/Shared/Domain/Security/`)

- Primitives typées en PHP pur : `Action` (`create`, `read`, `update`, `delete`), `PermissionNodeInterface`, `Permission`, `PermissionSet`, `SecurityScopeInterface`, `SecurityScopes`, `ActorRole` (`LEAD`, `COLLABORATOR`, `CTO`), `ActorRoleScope`, `CollaboratorAccessScope` (`collaboratorId`, `interviewId`, `sessionId`), `ResourceContextInterface`, `AuthenticatedSubject`, `Decision`, `DecisionAxis` (`rbac`, `scope`, `engine`) et `AccessDeniedException`.
- `PermissionDecisionMaker` fonctionne en mode refus par défaut (*fail-closed*) avec priorité au refus (*deny-overrides*) :
  - `decide(AuthenticatedSubject, Permission)` évalue les stratégies supportant un contexte `null` (axe RBAC) et refuse avec `engine.no_applicable_strategy` si aucune stratégie ne s'applique.
  - `decideOn(AuthenticatedSubject, Permission, ResourceContextInterface)` évalue les stratégies compétentes et exige au moins une décision positive d'axe `scope` (sinon refus `engine.no_scope_strategy`).
- `PermissionCatalog` et `PermissionNodeUniquenessPass` (enregistré dans `src/Kernel.php`) agrègent les services tagués `app.permission_node_provider`, assignent la priorité `100` à `RbacPermissionStrategy` sur `app.permission_strategy` et vérifient l'unicité globale des valeurs de nœuds lors de la compilation du conteneur. Tout provider doit être instanciable sans argument requis au constructeur.

### Contrôle applicatif, déclaratif et couche anti-corruption

- `AuthorizationGuard` (`src/Shared/Application/Security/`) expose `assertGranted()` et `assertGrantedOn()` et lève `AccessDeniedException` sur refus.
- `#[RequirePermission]` (`src/Shared/UserInterface/Security/Attribute/`) déclare une exigence RBAC sur un contrôleur ou une action. `RequirePermissionListener` (`KernelEvents::CONTROLLER`) l'évalue sur les requêtes principales et journalise les refus en niveau `info`.
- `HeaderApiAuthenticator` (firewall `main` stateless dans `config/packages/security.yaml`) authentifie via l'en-tête `X-Auth-Subject`, décode `X-Auth-Permissions` avec `ExternalPermissionDecoder` (format `<node>:<action>`, tout code inconnu ou mal formé est ignoré et journalisé en `warning`) et exécute les décodeurs de périmètre tagués `app.security_scope_decoder` (dont `ActorRoleScopeDecoder`, qui décode strictement `X-Auth-Role` en `ActorRoleScope` et rejette en `401` toute valeur mal formée) pour construire `SecurityUser` et `AuthenticatedSubject`.
- `ProblemAuthenticationEntryPoint` convertit toute absence ou échec d'authentification en réponse RFC 9457 HTTP `401` (`unauthorized`).

### Protection anti-bruteforce et vérification de mot de passe (`src/Shared/Application/Security/` et `src/Shared/Infrastructure/Security/`)

- `BruteforceProtectorInterface` (`check()`, `recordFailure()`, `reset()`) et `BruteforceDecision` définissent le contrat applicatif de limitation des tentatives d'authentification. `RateLimiterBruteforceProtector` implémente ce contrat avec `symfony/rate-limiter` et `symfony/lock` sur les limiteurs `interview_access_unlock_token_ip` et `interview_access_unlock_ip` (`config/packages/rate_limiter.yaml`).
- `ConstantTimePasswordVerifierInterface` définit la vérification de mot de passe en temps constant. `SymfonyConstantTimePasswordVerifier` s'appuie sur le hasher Symfony `interview_access` et exécute une vérification sur un hash factice lorsque le hash fourni est absent ou vide afin d'éviter toute fuite temporelle.

## 5. Endpoints HTTP et contrats

| Méthode et route | Environnement | Entrée / Sortie | Codes HTTP |
| --- | --- | --- | --- |
| `GET /problems` | `dev`, `test` | Page HTML listant les types d'erreurs documentés du `ProblemTypeCatalog` | `200` |
| `GET /problems/{slug}` | `dev`, `test` | Page HTML détaillant un type d'erreur RFC 9457 | `200`, `404` |
| `GET /qa` | `dev`, `test` | Paramètre optionnel `?run=<id>` ; tableau de bord HTML QA | `200` |
| `GET /qa.json` | `dev`, `test` | Paramètre optionnel `?run=<id>` ; dernier rapport et historique JSON | `200`, `404` |
| `GET /qa/infection` | `dev`, `test` | Rapport HTML de mutation Infection (`build/qa/infection.html`) | `200`, `404` |
| `GET /qa/coverage/` et `/qa/coverage/{path}` | `dev`, `test` | Rapport HTML de couverture PHPUnit (`build/qa/coverage/`) | `200`, `404` |
| `GET /qa/docs/` et `/qa/docs/{path}` | `dev`, `test` | Site statique MkDocs généré (`build/docs/`) | `200`, `404` |

`ProblemTypeDocumentationController` et `QaReportController` sont restreints aux environnements `dev` et `test` par `#[When(env: 'dev')]` et `#[When(env: 'test')]`. `ProblemDetailsSchema` (`src/Shared/UserInterface/OpenApi/`) décrit le schéma OpenAPI partagé des réponses d'erreur exposé dans `GET /api/doc.json`.

## 6. Gestion des erreurs API (RFC 9457) et codes d'erreur

### Pipeline de résolution

Sur les routes `/api` et `/api/*`, `ProblemInstanceListener` (`KernelEvents::EXCEPTION`, priorité `-1`) génère un identifiant d'instance `urn:uuid:<uuid-v7>` (`ProblemInstanceIdGenerator`), délègue la conversion à `ChainProblemResolver`, fusionne les en-têtes HTTP additionnels exposés par les resolvers implémentant `HttpHeadersAwareProblemInterface` (par exemple `Retry-After` sur un statut `429`), normalise via `ProblemDetailsNormalizer` et retourne une réponse `application/problem+json` (en-tête garanti par `ProblemContentTypeListener`). Les erreurs `>= 500` sont journalisées en `error` et les erreurs `4xx` en `info`.

`ChainProblemResolver` parcourt les resolvers tagués `app.problem_resolver` par priorité décroissante :

1. `ValidationFailedResolver` (priorité `100`) : `ValidationFailedException` (directe ou `previous`), convertie en `validation_failed` (`422`) avec JSON Pointers via `ViolationsToErrorsMapper` et `PropertyPathToJsonPointer`.
2. Resolvers dédiés des Bounded Contexts (par exemple `UserDomainExceptionResolver`).
3. `DomainExceptionResolver` (priorité `80`) : `AccessDeniedException` (`403` `forbidden`) et `ValidationException` (`422` `validation_failed`).
4. `UniqueConstraintViolationResolver` (priorité `60`) : `UniqueConstraintViolationException` DBAL (`409` `conflict`).
5. `HttpExceptionResolver` (priorité `40`) : exceptions `HttpExceptionInterface` (`>= 500` mappé vers `internal_server_error`, statuts `4xx` connus vers `ProblemType`, autres `4xx` vers `about:blank` et code `client_error`).
6. `FallbackResolver` : toute exception restante mappée vers `internal_server_error` (`500`, `about:blank`).

`ProblemTypeCatalog` agrège les fournisseurs tagués `app.problem_type_provider` et construit les URI de type à partir de `DEFAULT_URI` (`about:blank` lorsque `slug()` retourne `null`).

### Codes d'erreur fournis par `SharedProblemTypeProvider`

| Code | Slug (`/problems/{slug}`) | Statut HTTP | Condition |
| --- | --- | --- | --- |
| `bad_request` | `bad-request` | `400` | Requête mal formée ou paramètres invalides. |
| `unauthorized` | `unauthorized` | `401` | Authentification absente ou invalide. |
| `forbidden` | `forbidden` | `403` | Droits RBAC ou périmètre ReBAC insuffisants. |
| `resource_not_found` | `resource-not-found` | `404` | Ressource demandée introuvable. |
| `method_not_allowed` | `method-not-allowed` | `405` | Méthode HTTP non autorisée pour cet endpoint. |
| `conflict` | `conflict` | `409` | Conflit avec l'état courant ou contrainte d'unicité violée. |
| `unsupported_media_type` | `unsupported-media-type` | `415` | En-tête `Content-Type` absent ou non supporté. |
| `validation_failed` | `validation-failed` | `422` | Échec de validation d'un ou plusieurs champs (tableau `errors` avec JSON Pointers). |
| `too_many_requests` | `too-many-requests` | `429` | Trop de requêtes sur une fenêtre donnée ; réessayer après la durée indiquée dans `Retry-After`. |
| `internal_server_error` | *(aucun, `about:blank`)* | `500` | Erreur serveur interne non gérée. |

## 7. Cas limites, persistance et contraintes techniques

- **Types DBAL personnalisés** : `AbstractValueObjectIdType` déclare une colonne GUID et convertit les chaînes via `fromString()`. `AbstractValueObjectStringType` déclare une colonne chaîne (avec longueur par défaut surchargeable) et réhydrate via `fromPersistence()` pour ne pas casser la lecture de données historiques si une règle de validation se durcit.
- **Requêtes paginées (`FluentQueryBuilder`)** :
  - Échappe les jokers `LIKE` (`\`, `%`, `_`) via `likeContains()` et `likePrefix()`.
  - Vérifie le champ de tri contre une liste blanche explicite, place les valeurs nulles en dernier (`CASE WHEN ... IS NULL THEN 1 ELSE 0 END`), compare les champs de type date via `DATE_DIFF` et ajoute un tri secondaire déterministe sur `<alias>.id ASC`.
  - Calcule le total via `COUNT(DISTINCT <alias>.id)` sur un clone du `QueryBuilder` avant d'appliquer `offset` et `limit`.
- **Artefacts statiques de `QaReportController`** : les répertoires par défaut (`build/qa` et `build/docs`) peuvent être surchargés par `QA_REPORT_DIR` et `DOCS_BUILD_DIR`. Chaque chemin résolu par `realpath()` est vérifié contre le répertoire racine pour empêcher toute traversée de répertoire.
- **Frontières PHPArkitect spécifiques à `Shared`** : `App\Shared\Utility` ne doit avoir aucune dépendance externe ; `App\Shared\Problem` reste découplé de HTTP, Doctrine, Infrastructure et UserInterface ; les sous-classes de `FluentQueryBuilder` doivent être `final` dans `*\Infrastructure\Persistence\Doctrine\Listing`.
