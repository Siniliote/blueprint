# Architecture et vue d'ensemble du projet

Ce document décrit l'architecture, les conventions, l'infrastructure et l'outillage qualité actuellement implémentés dans le dépôt.

## Organisation des répertoires

```text
.
├── .agents/              Skills, règles et hooks pour les agents IA
├── .castor/              Définitions des tâches Castor (docker, db, symfony, qa, contracts, docs, worktree)
├── .github/              Workflows GitHub Actions, scripts et tests CI, configuration Dependabot
├── api/                  Application Symfony 8.2, Dockerfile, FrankenPHP et configurations QA PHP
│   ├── bin/              Console Symfony et wrapper PHPUnit
│   ├── config/           Configuration Symfony 8.2, routes, bundles, reference/schema
│   ├── frankenphp/       Caddyfile, surcharges PHP ini, entrypoint du conteneur
│   ├── mate/             Extensions et outils Symfony AI Mate
│   ├── public/           Contrôleur frontal web (index.php)
│   ├── scripts/          Scripts internes QA et préparation des bases de test
│   ├── src/              Code applicatif DDD (DataFixtures, Migrations, Shared, User, QuestionCatalog, Interview)
│   ├── templates/        Templates Twig pour /problems et /qa (dev/test)
│   └── tests/            Tests unitaires, d'intégration, fonctionnels et de contrat Pact
├── build/                Artefacts générés (build/qa/, build/pacts/, build/docs/, ignorés par Git)
├── docs/                 Documentation Docs-as-Code (ADRs, domaine, exploitation, PROJECT.md, CONTEXT.md)
├── mocks/                Mappings, fixtures et Dockerfile WireMock (provider et consommateurs externes)
└── scripts/              Scripts hôte (synchronisation des mocks externes et publication Pact)
```

## Bounded Contexts et couches

Le code suit une organisation DDD et hexagonale pragmatique sous `src/` :

- `src/Shared/` : primitives transverses, abstractions de bus, classes de base Domaine (`AggregateRoot`, `AbstractUid`, `AbstractStringValueObject`, `AbstractDomainEvent`), `Result` fonctionnel, moteur d'autorisation hybride RBAC / ReBAC, gestion des erreurs RFC 9457 et tableau de bord QA de développement.
- `src/User/` : Bounded Context de référence implémentant les opérations CRUD utilisateur.

Chaque Bounded Context est découpé en quatre couches :

| Couche | Responsabilité | Éléments clés dans `src/User/` |
| --- | --- | --- |
| `Domain` | Entités métier, value objects, événements de domaine, exceptions domaine, ports de repository | `Entity/User`, `ValueObject/Email`, `ValueObject/UserId`, `Event/*`, `Exception/*`, `Repository/UserRepository` |
| `Application` | Orchestration des cas d'usage (commandes, requêtes, handlers, DTO de lecture, ports finder) | `Command/*`, `Query/*`, `DTO/UserView` |
| `Infrastructure` | Adaptateurs techniques et framework (Doctrine, Messenger, validation, resolvers d'erreurs) | `Persistence/Doctrine/*`, `Id/SymfonyUuidGenerator`, `Problem/*`, `Resolver/*`, `Validation/UserValidation` |
| `UserInterface` | Points d'entrée (contrôleurs HTTP, DTO de payload de requête) | `Http/Controller/UserController`, `Http/Payload/*` |

## Règles d'architecture vérifiées (PHPArkitect)

`phparkitect.php` vérifie les frontières architecturales dans `src/` :

1. `Domain` ne dépend pas de `Application`, `Infrastructure`, `UserInterface`, `Symfony` ni `Doctrine` (sauf les attributs `Doctrine\ORM\Mapping` et `Symfony\Component\Uid`).
2. `Application` ne dépend pas de `Infrastructure`, `UserInterface`, Doctrine ORM/DBAL, ni des composants Symfony HTTP, Messenger, Validator ou DependencyInjection.
3. `UserInterface` ne dépend pas de `Infrastructure` ni de Doctrine ORM/DBAL.
4. Les classes `*Repository` dans `Domain\Repository` doivent être des interfaces.
5. Les classes dans `Domain\ValueObject` et `Domain\Event` doivent être `readonly`, et `final` lorsqu'elles sont concrètes.
6. Les classes `*Controller` doivent résider dans `UserInterface` (ou `Presentation`/`Controller`).
7. Les commandes console étendant `Symfony\Component\Console\Command\Command` doivent résider dans `UserInterface` ou `Infrastructure`.
8. `App\Shared\Utility` n'a aucune dépendance externe (aucune couche applicative, framework ou interface PSR).
9. `App\Shared\Problem` reste découplé de HTTP, Doctrine, Infrastructure et UserInterface.
10. Les `*ListProviderInterface` dans `Domain\Listing` doivent être des interfaces, et les sous-classes de `FluentQueryBuilder` doivent être `final` dans `*\Infrastructure\Persistence\Doctrine\Listing`.
11. Isolation dynamique des Bounded Contexts : `App\Shared` ne dépend d'aucun Bounded Context, et chaque Bounded Context est isolé de tous les autres Bounded Contexts détectés dans `src/`.

## CQRS, Messenger et événements de domaine

Voir [ADR-0003](adr/0003-cqrs-and-domain-events-architecture.md) pour la justification complète de conception.

- Trois bus Messenger sont définis dans `config/packages/messenger.yaml` :
  - `command.bus` (porté par `MessengerCommandBus`, encapsule les handlers dans `doctrine_transaction`)
  - `query.bus` (porté par `MessengerQueryBus`)
  - `event.bus` (porté par `MessengerEventBus`, autorise zéro handler)
- Les handlers s'enregistrent via des attributs personnalisés dans `App\Shared\Application\Bus\Attribute` : `#[AsCommandHandler]`, `#[AsQueryHandler]` et `#[AsEventListener]`.
- Les commandes et requêtes s'exécutent de manière synchrone, sauf si une commande implémente `AsyncCommand`.
- Les messages `DomainEvent` et `AsyncCommand` sont routés vers le transport Doctrine `async` (table `messenger_messages`).
- Les agrégats enregistrent leurs événements de domaine en interne via `AggregateRoot::record()`. `DomainEventDispatcherListener` collecte les événements enregistrés lors du `onFlush` Doctrine et les distribue via `EventBusInterface` lors du `postFlush`.
- Les lectures simples (`Get*`, `List*`) contournent les entités Doctrine ORM et interrogent PostgreSQL via DBAL (`DbalUserFinder`), en retournant des DTO `UserView`.
- Les recherches et listings paginés (`Search*`) utilisent un port Domaine `*ListProviderInterface`, `FluentQueryBuilder` et `DataLoaderInterface`, en retournant `PaginatedResponse<T>` (voir [ADR-0006](adr/0006-paginated-listings-and-search-architecture.md) et le [playbook des listings paginés](guides/listings.md)).

## Primitives domaine et persistance

Voir [ADR-0002](adr/0002-doctrine-custom-types-for-value-objects-and-uuids.md) et [ADR-0004](adr/0004-functional-error-handling-result-and-validated-value-objects.md).

- Les value objects étendent `AbstractUid` (UUID v7 basé sur `symfony/uid`) ou `AbstractStringValueObject`.
- La validation utilise `App\Shared\Utility\Result` (`ok`, `err`, `combine`) et `ValidationException` pour agréger plusieurs erreurs de validation sans échouer dès la première erreur.
- Les types personnalisés Doctrine DBAL 4 (`AbstractValueObjectIdType`, `AbstractValueObjectStringType`) sont enregistrés automatiquement via `#[AsDbalType]` (`EmailType`, `UserIdType`).
- `EntityValidationListener` valide les entités avec Symfony Validator lors des événements Doctrine `prePersist` et `preUpdate` via `UserValidation` (`#[ExtendsValidationFor]`).

## Gestion des erreurs API (RFC 9457)

Voir [ADR-0001](adr/0001-api-error-handling-rfc-9457.md).

- Les requêtes sous `/api` retournent les erreurs en `application/problem+json` selon la RFC 9457 (`type`, `title`, `status`, `detail`, `instance`, `code` et `errors` optionnel avec JSON Pointers).
- Les exceptions sont converties via une chaîne de resolvers (`ChainProblemResolver`) :
  - `ValidationFailedResolver` (violations Symfony Validator / `#[MapRequestPayload]`)
  - `UserDomainExceptionResolver` (exceptions domaine du Bounded Context User)
  - `DomainExceptionResolver` (`ValidationException`, `AccessDeniedException` -> HTTP 403 `ProblemType::Forbidden`)
  - `UniqueConstraintViolationResolver` (violations de contrainte d'unicité DBAL -> HTTP 409)
  - `HttpExceptionResolver` (exceptions HTTP)
  - `FallbackResolver` (exceptions non gérées)
- Les types d'erreurs sont fournis par chaque Bounded Context via `ProblemTypeProviderInterface` (`SharedProblemTypeProvider`, `UserProblemTypeProvider`) et collectés par `ProblemTypeCatalog`.
- `ProblemTypeDocumentationController` expose la documentation lisible sur `/problems` et `/problems/{slug}`.

## Autorisation hybride (RBAC et périmètre ReBAC)

Voir [ADR-0007](adr/0007-hybrid-authorization-rbac-rebac.md) pour la décision d'architecture complète.

### Modèle typé et moteur de décision (`Shared/Domain/Security`)

- Les primitives d'autorisation sont définies en PHP pur dans `src/Shared/Domain/Security/` : `Action` (`Create`, `Read`, `Update`, `Delete`), `PermissionNodeInterface`, `Permission`, `PermissionSet`, `SecurityScopeInterface`, `SecurityScopes`, `ResourceContextInterface` et `AuthenticatedSubject` (`identifier`, `permissions`, `scopes`).
- `PermissionDecisionMaker` orchestre les stratégies implémentant `PermissionStrategyInterface` (taguées `app.permission_strategy`), dont `RbacPermissionStrategy` pour l'axe RBAC et les stratégies de périmètre propres à chaque Bounded Context.
- Le décideur applique une règle *fail-closed* à veto (*deny-overrides*) et retourne un objet `Decision` (`granted`, `DecisionAxis`, `reason`, `context`) :
  - `decide(AuthenticatedSubject, Permission)` évalue uniquement l'axe RBAC.
  - `decideOn(AuthenticatedSubject, Permission, ResourceContextInterface)` évalue l'axe RBAC et exige au moins une stratégie compétente d'axe `scope` pour accorder l'accès.
- `PermissionCatalog` agrège les nœuds déclarés par chaque Bounded Context via `PermissionNodeProviderInterface` (tag `app.permission_node_provider`).
- `PermissionNodeUniquenessPass` (enregistré dans `src/Kernel.php`) injecte les fournisseurs et stratégies dans `PermissionCatalog` et `PermissionDecisionMaker`, et vérifie l'unicité globale des valeurs de nœuds lors de la compilation du conteneur et de `lint:container`.

### Garde applicatif et attribut déclaratif

- `AuthorizationGuard` (`src/Shared/Application/Security/`) fournit `assertGranted()` et `assertGrantedOn()`, qui lèvent `AccessDeniedException` (`App\Shared\Domain\Security\Exception\AccessDeniedException`) en cas de refus.
- `#[RequirePermission(node: ..., action: ...)]` (`src/Shared/UserInterface/Security/Attribute/`) déclare l'exigence RBAC sur un contrôleur ou une action sans dépendre d'`Infrastructure`.
- `RequirePermissionListener` (`src/Shared/Infrastructure/Security/`, abonné à `KernelEvents::CONTROLLER`) lit les attributs `#[RequirePermission]` et appelle `PermissionDecisionMaker::decide()`.

### Couche anti-corruption

- Aucune chaîne de permission externe ne circule en dehors d'`Infrastructure`.
- `ExternalPermissionDecoder` (`src/Shared/Infrastructure/Security/`) convertit les codes externes `<node>:<action>` de l'en-tête `X-Auth-Permissions` en `PermissionSet`. Tout code inconnu ou mal formé est ignoré (*fail-closed*) et journalisé en niveau `warning`.
- `SecurityScopeDecoderInterface` (tag `app.security_scope_decoder`) permet à chaque Bounded Context de décoder ses propres périmètres serveur dans `HeaderApiAuthenticator`.

### Défense en profondeur (401 / 403 / 5xx)

1. **Authentification stateless (`401` / `5xx`)** : `HeaderApiAuthenticator` construit `SecurityUser` et `AuthenticatedSubject` côté serveur. En cas d'absence ou d'invalidité du sujet, `ProblemAuthenticationEntryPoint` renvoie une réponse RFC 9457 HTTP `401` (`unauthorized`). Une indisponibilité d'un fournisseur d'identité externe produit une erreur serveur HTTP `5xx`.
2. **Contrôleur (axe RBAC, `403`)** : `#[RequirePermission]` vérifie le droit d'action avant l'exécution du cas d'usage.
3. **Handler CQRS (axes RBAC et périmètre, `403`)** : `AuthorizationGuard::assertGrantedOn()` contrôle l'accès sur la ressource cible, et les requêtes de listing paginées filtrent les données en SQL à partir des `SecurityScopes` serveur. Toute `AccessDeniedException` est convertie en réponse RFC 9457 HTTP `403` (`ProblemType::Forbidden`) par `DomainExceptionResolver`.

## Docker et environnements

- `Dockerfile` définit quatre étapes :
  - `frankenphp_base` : FrankenPHP sur PHP 8.5 avec `apcu`, `intl`, `opcache`, `zip`, `pdo_pgsql` et Caddyfile.
  - `frankenphp_dev` : ajoute `xdebug`, `pcov` (inactif par défaut via `pcov.enabled = 0`), `ffi`, `sockets`, `acl`, l'utilisateur `nonroot`, `symfony-lsp`, et exécute FrankenPHP avec `--watch`.
  - `frankenphp_prod_builder` : installe les dépendances `--no-dev`, génère l'autoloader autoritaire et `.env.local.php`, et collecte les bibliothèques partagées avec `libtree`.
  - `frankenphp_prod` : image minimale `debian:13-slim` exécutée en `USER 33` (`www-data`) avec les bits setuid/setgid supprimés.
- Fichiers Compose :
  - `compose.yaml` : services de base `php` et `database` (PostgreSQL 16).
  - `compose.override.yaml` : montage de développement, cible d'image dev, port PostgreSQL exposé.
  - `compose.ci.yaml` : surcharge CI désactivant Xdebug (`XDEBUG_MODE: "off"`), la surveillance de fichiers du worker (`FRANKENPHP_WORKER_CONFIG: ""`) et `--watch`, plaçant PostgreSQL en `tmpfs` et montant les caches Composer, PHPStan et PHP-CS-Fixer.
  - `compose.prod.yaml` : cible de production nécessitant `APP_SECRET` et `POSTGRES_PASSWORD`.
  - `compose.mock.yaml` : profil optionnel `mock` démarrant les conteneurs WireMock (`provider-mock`, `external-bc-mock`).
- Au démarrage du conteneur, `frankenphp/docker-entrypoint.sh` installe les dépendances Composer si `vendor/` est vide, attend PostgreSQL, exécute les migrations présentes dans `src/Migrations/` et configure les ACL de `var/` en `dev`.

## Assurance qualité et CI

### Suite QA locale

L'outillage QA local s'appuie sur un point d'entrée unique pour les linters (`scripts/qa-lint.sh`) et sur l'exécution parallèle via `Castor\parallel()` après préchauffage du cache Symfony `dev` (`php bin/console cache:warmup`) :

- `scripts/qa-lint.sh` regroupe les 5 contrôles de validation (`lint:container`, `lint:yaml config/`, `lint:twig templates/`, `nelmio:apidoc:dump --format=json` avec validation JSON, et `doctrine:schema:validate --skip-sync`) dans un script unique exécuté avec `XDEBUG_MODE=off` et réutilisé par `castor lint`, `castor qa:fast`, `castor qa` et la CI.
- `castor docs:check` exécute `markdownlint-cli2` et `lychee --offline` en parallèle via `Castor\parallel()` et restitue leurs résultats sans mélange de sorties.
- `castor qa:fast` exécute `php-cs-fixer fix` de manière synchrone (sauf avec `--no-fix`), lance `cache:warmup`, puis parallélise via `Castor\parallel()` les vérifications en lecture seule (`php-cs-fixer check` si `--no-fix`, PHPStan, PHPArkitect, `scripts/qa-lint.sh` sur `5/5`, `markdownlint-cli2` et `lychee` sur `2/2`), avant PHPUnit sans couverture PCOV.
- `castor qa` lance `cache:warmup`, exécute en parallèle via `Castor\parallel()` les vérifications statiques, `scripts/qa-lint.sh` (`5/5`) et les 3 contrôles documentaires (`markdownlint-cli2`, `lychee` et build strict MkDocs Material, `3/3`), puis enchaîne PHPUnit avec couverture PCOV, Pact et Infection, et génère le tableau de bord HTML/JSON dans `build/qa/` servi sur `/qa` (voir [docs/guides/qa-report.md](guides/qa-report.md)) :

1. PHP-CS-Fixer (`.php-cs-fixer.dist.php`)
2. PHPStan (`phpstan.dist.neon`, niveau `max` avec Symfony, `objectManagerLoader` Doctrine, strict rules, détecteur de code mort et appels interdits)
3. PHPArkitect (`phparkitect.php`)
4. Linters regroupés via `scripts/qa-lint.sh` (`lint:container`, `lint:yaml`, `lint:twig`, `openapi:dump` avec validation JSON, `doctrine:schema:validate --skip-sync`)
5. Documentation (`markdownlint-cli2`, `lychee --offline` et build strict MkDocs Material dans `build/docs/`)
6. PHPUnit (`phpunit.dist.xml`, `Project Test Suite`) avec couverture PCOV (JUnit, Clover, HTML et couverture XML partagée avec Infection)
7. Tests de contrat Pact (suites `contract-consumer` et `contract-provider` ; voir [docs/guides/mock-and-contracts.md](guides/mock-and-contracts.md))
8. Tests de mutation Infection (`infection.json5`, `--min-msi=85 --min-covered-msi=90`)

### Intégration continue

`.github/workflows/ci.yaml` exécute quatre jobs lors des push sur `main`, des événements `pull_request` par défaut et des déclenchements manuels (`workflow_dispatch`) :

1. **Lint (Docker, Shell, Compose)** (`lint`) : Hadolint sur `Dockerfile`, ShellCheck sur `frankenphp/docker-entrypoint.sh`, `scripts/qa-lint.sh`, `scripts/qa-static-ci.sh`, `scripts/prepare-test-databases.sh`, `.github/scripts/*.sh` et `tests/ci/*.sh`, et `docker compose config -q` sur les configurations dev, ci, mock et prod.
2. **Docs (Markdown, Links & Build)** (`docs`) : `markdownlint-cli2`, `lychee --offline --include-fragments` et build strict MkDocs Material (`mkdocs build --strict`) dans `build/docs`.
3. **Tests & PHP QA** (`tests`, Option CI-A) : construit l'image `frankenphp_dev`, démarre la stack Docker avec `compose.ci.yaml` (PostgreSQL en `tmpfs`, Xdebug désactivé, caches montés), vérifie l'accessibilité HTTP, puis :
   - exécute `php bin/console cache:warmup` pour préchauffer le cache Symfony `dev` ;
   - lance `scripts/qa-static-ci.sh` dans le conteneur `php` (avec `GITHUB_ACTIONS=true` et `XDEBUG_MODE=off`) pour exécuter en parallèle 5 tâches (`composer validate --strict` puis `composer audit --locked`, `php-cs-fixer check --diff`, `phpstan analyse --no-progress`, `phparkitect check`, et `scripts/qa-lint.sh`), attendre leur fin dans un ordre fixe, afficher un résumé ordonné et regrouper les journaux par outil sans mélange (`::group::` en cas de succès, `::error` en cas d'échec) ;
   - crée la base de données `test`, exécute les migrations Doctrine, puis valide la synchronisation du schéma en base via `php bin/console -e test doctrine:schema:validate --skip-mapping` (complétant la validation du mapping déjà réalisée par `--skip-sync` dans `scripts/qa-lint.sh`) ;
   - exécute PHPUnit avec couverture PCOV partagée dans `build/qa/infection-coverage/`, les tests de contrat Pact Consumer/Provider et les tests de mutation Infection (`--skip-initial-tests`).
4. **Build Prod Image** (`build-prod`) : construit l'image `frankenphp_prod` (`--no-dev`) pour détecter les régressions d'empaquetage en production.

En complément, le workflow dédié `.github/workflows/docs-pr-gate.yaml` (`Docs PR Gate`, job `docs-pr-gate`) exécute `.github/scripts/docs-pr-gate.sh` sur les événements `pull_request` de types `opened`, `synchronize`, `reopened`, `edited`, `labeled` et `unlabeled`. Lorsque des fichiers dans `src/` ou `config/` sont modifiés, cette porte exige une mise à jour documentaire (`docs/`, `docs/CONTEXT.md`, `docs/PROJECT.md`, `AGENTS.md` ou `README.md`), le label GitHub `no-doc-needed` ou la case `no-doc-needed` cochée avec un motif réel non vide dans la description de la Pull Request. La séparation dans un workflow indépendant réévalue automatiquement cette porte lors d'une modification de description ou de labels sans relancer les jobs de build et de tests PHP de `.github/workflows/ci.yaml`.

#### Critères de bascule vers l'Option CI-B

L'architecture CI retenue dans `.github/workflows/ci.yaml` correspond à l'**Option CI-A** : les vérifications statiques (`scripts/qa-static-ci.sh`) et les tests avec base de données restent dans le même job `tests`, ce qui évite de démarrer un second runner et de charger l'image `frankenphp_dev` une deuxième fois.

Un découpage en deux jobs distincts (**Option CI-B** : un job `php-static` sans service PostgreSQL et un job `php-tests` avec PostgreSQL) devra être envisagé lorsque l'un des critères suivants sera observé :

- le temps des vérifications statiques dépasse durablement le coût fixe de démarrage d'un second runner et de chargement de l'image Docker ;
- le runner GitHub Actions (4 vCPU) atteint une saturation CPU ou RAM pendant l'exécution parallèle de `scripts/qa-static-ci.sh` ;
- l'allongement de la suite PHPUnit, Pact et Infection justifie d'obtenir un retour statique rapide indépendant de la base de données.

Dependabot (`.github/dependabot.yaml`) vérifie chaque semaine les mises à jour Docker, Composer et GitHub Actions avec un délai de 7 jours.
