# Rapport d'audit complet — `blueprint`

- **Date** : 2026-12-23
- **Agents déployés** :
  1. **DDD Architecture Auditor** (frontières DDD, CQRS, Value Objects, Événements de Domaine, alignement ADR 0001–0004, PHPArkitect)
  2. **Symfony & Doctrine Reviewer** (conventions Symfony 8.2 / `AGENTS.md`, Doctrine ORM 3 / DBAL 4, Messenger, RFC 9457, OpenAPI, `ExtendsValidationFor`)
  3. **QA & Security Reviewer** (couverture de tests, PHPStan, PHP-CS-Fixer, Infection, PHPUnit, CI/CD, Docker/FrankenPHP, Castor, sécurité API)

---

## Synthèse exécutive

Les fondations du projet sont solides : découpage DDD/CQRS lisible, `castor qa` vert (56 tests / 219 assertions, 0 violation PHPArkitect sur 88 classes, 100 % MSI sur `Result`), types DBAL 4 auto-enregistrés via `#[AsDbalType]`, gestion d'erreurs RFC 9457 découplée par Bounded Context, et image `frankenphp_prod` bien durcie (multi-stage `debian:13-slim`, `USER 33`, sans setuid/setgid).

L'audit croisé des 3 agents a toutefois mis en évidence **11 problèmes critiques (High)**, **13 axes d'amélioration importants (Medium)** et **9 améliorations mineures (Low)**, dont plusieurs bugs réels non détectés par la suite QA actuelle (build prod cassé, double exécution `AsyncCommand`, collision OpenAPI, migrations ignorées dans l'entrypoint, incohérence RFC 9457 sur les 4xx non mappés).

---

## 1. Problèmes critiques (**High**)

| # | Domaine | Problème | Fichiers concernés | Recommandation |
| :--- | :--- | :--- | :--- | :--- |
| **H1** | Packaging / Prod | **Build Docker prod (`--no-dev`) cassé** : `symfony/monolog-bundle`, `nelmio/api-doc-bundle` et `symfony/twig-bundle` sont en `require-dev` (ou transitifs dev) mais activés dans `config/bundles.php` pour `['all' => true]`. | `composer.json:10-40`, `config/bundles.php:8-12`, `Dockerfile:106-115` | Déplacer `monolog-bundle` et `twig-bundle` dans `require` ; soit déplacer `nelmio/api-doc-bundle` dans `require`, soit le limiter à `dev`/`test` dans `bundles.php` et ses configs. Ajouter un job CI qui build `frankenphp_prod`. |
| **H2** | Messenger / CQRS | **Double exécution d'`AsyncCommand` + double `doctrine_transaction`** : `AsyncCommand extends Command`, donc le routing `AsyncCommand: async` + `Command: sync` envoie chaque `AsyncCommand` dans les **deux** transports et fait traverser `doctrine_transaction` deux fois aux commandes synchrones. | `config/packages/messenger.yaml:16-30`, `src/Shared/Application/Bus/AsyncCommand.php:7` | Supprimer le transport `sync` et les routes `Command: sync` et `Query: sync` (les messages non routés sont exécutés nativement en synchrone en un seul passage). |
| **H3** | OpenAPI | **Collision de schéma cassant `nelmio:apidoc:dump`** : `#[OA\Schema(schema: 'ProblemDetails')]` entre en conflit avec `#[Model(type: ProblemDetailsSchema::class)]` (`Multiple definitions for @OA\Schema`). | `src/Shared/UserInterface/OpenApi/ProblemDetailsSchema.php:12-17`, `src/User/UserInterface/Http/Controller/UserController.php:63-163` | Retirer `schema: 'ProblemDetails'` (laisser `#[Model]` gérer l'enregistrement) ou référencer `#/components/schemas/ProblemDetails` directement. |
| **H4** | RFC 9457 | **Statuts 4xx non mappés renvoyés en `Internal Server Error`** : un `415 Unsupported Media Type` (mauvais `Content-Type` sur `#[MapRequestPayload]`) retourne `status: 415`, `title: "Internal Server Error"`, `code: "internal_server_error"`. | `src/Shared/Infrastructure/Resolver/HttpExceptionResolver.php:31-41`, `src/Shared/Problem/ProblemType.php:73-84` | Ajouter `415` dans `ProblemType` et, pour tout autre 4xx en `about:blank`, utiliser `Response::$statusTexts[$status]` et un code `client_error` (jamais `internal_server_error`). |
| **H5** | Docker / Doctrine | **Migrations jamais exécutées au démarrage du conteneur** : `docker-entrypoint.sh` cherche `./migrations` alors que les migrations résident dans `./src/Migrations`. | `frankenphp/docker-entrypoint.sh:36`, `config/packages/doctrine_migrations.yaml:4` | Corriger le chemin en `./src/Migrations` (avec `--allow-no-migration`). |
| **H6** | Doctrine / Events | **Risques sur `DomainEventDispatcherListener`** : (1) si un `flush()` échoue en SQL après `onFlush()`, `$this->aggregateRoots` n'est pas vidé avant `reset()` (risque d'événements fantômes) ; (2) un agrégat levant un événement sans modifier de colonne mappée est ignoré ; (3) avec un broker externe, `postFlush()` précède `COMMIT`. | `src/Shared/Infrastructure/Doctrine/DomainEventDispatcherListener.php:25-60`, `tests/Shared/Infrastructure/Bus/BusWiringTest.php:43-50` | Ajouter un test de rollback SQL réel après `onFlush()`, purger sur erreur/clear, et envisager l'option native `outbox:` de Symfony 8.2 si un broker externe est introduit. |
| **H7** | Sécurité / Docker | **Secrets par défaut en prod & Mercure anonyme** : `compose.prod.yaml` n'impose pas `POSTGRES_PASSWORD` (hérite de `!ChangeMe!`) et `Caddyfile` expose `/.well-known/mercure` avec `anonymous` + `subscriptions` alors que Mercure n'est pas utilisé. | `compose.yaml:8-15,45`, `compose.prod.yaml:1-12`, `frankenphp/Caddyfile:26-48` | Exiger `${POSTGRES_PASSWORD:?}` dans `compose.prod.yaml` et retirer le bloc `mercure` (ou `anonymous`/`subscriptions`) du `Caddyfile`. |
| **H8** | Sécurité / API | **Absence d'authentification / autorisation et de pagination sur `/api/users`** : endpoints publics sans `symfony/security-bundle` et `DbalUserFinder::findAll()` sans `LIMIT` (vecteur DoS, alors que `PaginatedView` existe déjà). | `src/User/UserInterface/Http/Controller/UserController.php`, `src/User/Infrastructure/Persistence/Doctrine/Finder/DbalUserFinder.php:34-41` | Implémenter la pagination via `#[MapQueryString]` + `PaginatedView` (bornes `perPage <= 100`) et intégrer `symfony/security-bundle` (ou documenter le prérequis). |
| **H9** | CI/CD | **Pipeline GitHub Actions quasi inactif** : PHPUnit et Doctrine sont commentés ; aucun job ne lance PHPStan, PHP-CS-Fixer, PHPArkitect, `composer audit` ni le build `frankenphp_prod` ; Trivy et Checkov sont désactivés. | `.github/workflows/ci.yaml:43-77` | Activer toute la suite QA + `composer audit --locked` + build `frankenphp_prod` + réactiver les scans sécurité et épingler les actions par SHA. |
| **H10** | DDD / Invariants | **Invariants `firstName`/`lastName` déportés en Infrastructure** : `User::register()` / `updateProfile()` acceptent des chaînes vides ou > 100 caractères en mémoire ; la validation repose uniquement sur `UserValidation` + `EntityValidationListener` au `prePersist`/`preUpdate`. | `src/User/Domain/Entity/User.php:48-49,83-84`, `src/User/Infrastructure/Validation/UserValidation.php`, `src/Shared/Infrastructure/Doctrine/EntityValidationListener.php` | Protéger les invariants directement dans le Domaine (VOs `FirstName`/`LastName` ou validation explicite dans `User`) et évaluer la pertinence de `EntityValidationListener` (de plus, `prePersist` ne revalide pas une mutation entre `persist()` et `flush()`). |
| **H11** | DDD / ADR-0004 | **`Result::combine()` et `ValidationException::fromErrors()` inutilisés en production** : le Notification Pattern n'est appelé que dans les tests ; tous les handlers appellent `fromString()` directement. | `src/Shared/Utility/Result.php`, `src/Shared/Domain/Exception/ValidationException.php`, `src/User/Application/Command/*Handler.php` | Exploiter `Result::combine()` dans `CreateUserHandler` / `UpdateUserHandler` (avec VOs `FirstName`/`LastName`) et aligner `AbstractUid::create()` sur `Result<static, \DomainException>`. |

---

## 2. Améliorations importantes (**Medium**)

### Architecture DDD & PHPArkitect
- **M1 — Règles PHPArkitect manquantes** (`phparkitect.php`) :
  - `Application` n'est pas isolé de `Symfony\Component\Messenger`, `Symfony\Component\Validator`, `Symfony\Component\DependencyInjection`, `Symfony\Component\Routing`.
  - `App\Shared\Utility` n'a pas de règle garantissant 0 dépendance (`App\*`, `Symfony\*`, `Doctrine\*`).
  - `App\*\Application\DTO` / `Query` peuvent encore importer `App\*\Domain\Entity` (d'où `UserView::fromEntity(User)` inutilisé en `src/`).
  - Règle #8 (`App\Shared` ↛ `App\User`) codée en dur : prévoir une liste centralisée des Bounded Contexts pour protéger aussi les futurs contextes entre eux.
  - Ajouter des règles CQRS (`*Command` → `final readonly` + `Command`, `*Query` → `final readonly` + `Query`, `*Handler` → `final readonly`, `*Exception` → `final` + `\DomainException`).
- **M2 — `src/Shared/Problem/` hors couches DDD et sans détection de collision de slugs** (`src/Shared/Problem/ProblemTypeCatalog.php`) : mélange contrats purs et attributs Symfony DI (`#[Autowire]`, `#[AutowireIterator]`), et `findBySlug()` retourne silencieusement le premier type trouvé en cas de collision entre providers.
- **M3 — `UserView::fromEntity()` est du code mort dans `src/`** (`src/User/Application/DTO/UserView.php:21-31`) : appelé uniquement dans `UserHandlersTest` ; crée un couplage Write → Read inutile.
- **M4 — Dérive documentaire des ADR** (`docs/adr/0001-*.md`, `0003-*.md`, `0004-*.md`) :
  - ADR-0001 décrit encore `ProblemType` comme enum fermé dans `Shared` (contradictoire avec `UserProblemType` et la règle PHPArkitect #8) ; `DomainExceptionResolver` ne gère plus que `ValidationException` (à renommer `ValidationExceptionResolver`).
  - ADR-0003 et ADR-0004 contiennent encore des chemins/références de `blueprint_old` (`src/Kernel/Bus/`, `src/Business/Contexts/Greeting`, `deptrac.yaml`, `config/packages/messenger.php`).

### Symfony, Doctrine & Messenger
- **M5 — Bruit de configuration contraire à `AGENTS.md`** :
  - `config/packages/messenger.yaml:12-14` (`enabled: true` et `allow_no_senders: true` sont les défauts).
  - `config/packages/doctrine_migrations.yaml:5` (`enable_profiler: false` est le défaut).
  - `config/packages/doctrine.yaml:12,16` (`validate_xml_mapping: true` inutile en mode attributs, `auto_mapping: true` inutile avec mapping explicite).
- **M6 — `DbalUserFinder` : timezones et tri non déterministe** (`src/User/Infrastructure/Persistence/Doctrine/Finder/DbalUserFinder.php:34-56`) : `TIMESTAMP(0) WITHOUT TIME ZONE` + `new \DateTimeImmutable($row['created_at'])` sans fuseau explicite (préférer `datetimetz_immutable` ou `UTC` + `ClockInterface`) ; `ORDER BY created_at DESC` non déterministe à la seconde (préférer `ORDER BY created_at DESC, id DESC` + index).
- **M7 — Messenger : sérialiseur PHP natif, pas de worker ni de middlewares de résilience** (`config/packages/messenger.yaml`, `compose.yaml`) : basculer vers `messenger.transport.symfony_serializer` (JSON), activer `identity_stamps: true`, définir `retry_strategy` explicitement, ajouter un service `worker` avec `doctrine_ping_connection` / `--memory-limit` / `--time-limit`.
- **M8 — OpenAPI incomplet** (`config/packages/nelmio_api_doc.yaml`, `UserController.php`, `UserView.php`) : métadonnées placeholder (`My App`), manque réponses `400`/`415` et header `Location` sur `201`, `UserView` sans formats (`uuid`, `email`, `date-time`), `/api/doc.json` exposé en prod sans protection.

### QA, Tests & Sécurité
- **M9 — Couverture de tests API & infrastructure incomplète** :
  - `UserControllerTest` : manquent assertion `Location` sur `201`, erreurs `400`/`404`/`409`/`422` sur `PUT` et `DELETE`, `PUT` conservant le même email, `405` (header `Allow`), `415`, JSON malformé, bornes de longueur (`180`/`100`), liste vide et tri `GET /api/users`.
  - `UserValidationTest` : seul `prePersist` est testé (`preUpdate` non couvert).
  - Absence de tests dédiés pour `ProblemContentTypeListener`, `ProblemDetailsNormalizer`, `ViolationsToErrorsMapper`, tous les codes de `HttpExceptionResolver` et `UserDomainExceptionResolver`, `MessengerEventBus` (1 exception) et `MessengerCommandBus` (multi-exceptions).
- **M10 — PHPStan & Infection perfectibles** (`phpstan.dist.neon`, `infection.json5`) : niveau `6` au lieu de `8`/`max`, `doctrine.objectManagerLoader` non configuré, `phpstan-strict-rules` / `phpstan-phpunit` absents, `containerXmlPath` cassant en CI sans warmup préalable, et aucun seuil `--min-msi` / `--min-covered-msi` sur Infection.
- **M11 — Sécurité HTTP manquante** (`frankenphp/Caddyfile`, `composer.json`) : pas de headers de sécurité (`nosniff`, `X-Frame-Options`, `HSTS`, `CSP`, `Referrer-Policy`), pas de `request_body { max_size }`, pas de rate limiting (`symfony/rate-limiter`), pas de politique CORS, et énumération d'emails possible via `UserEmailAlreadyExistsException`.
- **M12 — Incohérences Docker / Castor** (`compose.yaml:12,41`, `frankenphp/docker-entrypoint.sh:42-46`, `Dockerfile:4,78-84,139`) : `serverVersion=15` vs image `postgres:16-alpine` ; `setfacl` sur `nonroot` vs UID hôte dynamique dans Castor (problème si UID hôte ≠ 1000) ; images et `symfony-lsp` non épinglés par digest/checksum ; `castor lint` utilise `--skip-sync`.

---

## 3. Améliorations mineures (**Low**)

- **L1 — Nouveautés Symfony 8.2 Messenger** : `unwrap_exceptions: true` et `messages: [...]` sur les bus permettent de supprimer le boilerplate `unwrapException()` dans `MessengerCommandBus` / `MessengerQueryBus` / `MessengerEventBus`.
- **L2 — Asymétrie DBAL Types** : `AbstractValueObjectIdType::convertToDatabaseValue()` accepte `string` tandis qu'`AbstractValueObjectStringType` le rejette ; `AbstractValueObjectIdType::convertToPHPValue()` utilise `fromString()` au lieu de `create()`.
- **L3 — Nommage et conventions** : suffixe `Interface` absent sur `UserRepository` et `IdGenerator` (présent partout ailleurs) ; `CreateUserCommand` prend `UserId` alors que `UpdateUserCommand`/`DeleteUserCommand` prennent `string` ; `UserView` dans `Application\DTO` vs `PaginatedView` dans `Application\Query` ; `CreateUserPayload` et `UpdateUserPayload` identiques ; constantes de longueur (`100`, `180`) dupliquées.
- **L4 — `IdGenerator` / `SymfonyUuidGenerator`** : redondant avec `UserId::generate()` si aucun générateur déterministe partagé n'est utilisé pour `EventId` et `ClockInterface`.
- **L5 — Préfixe `/api` trop permissif** (`ProblemInstanceListener.php:34`) : `str_starts_with($path, '/api')` matche `/api-foo` ; préférer `'/api' === $path || str_starts_with($path, '/api/')`.
- **L6 — `ProblemContentTypeListener` redondant** : `ProblemInstanceListener` positionne déjà `Content-Type: application/problem+json` sur la `JsonResponse`.
- **L7 — `Email` Unicode** (`src/User/Domain/ValueObject/Email.php`) : `FILTER_VALIDATE_EMAIL` sans `FILTER_FLAG_EMAIL_UNICODE` rejette les emails multibytes mentionnés dans ADR-0004.
- **L8 — Durcissement PHP-CS-Fixer & PHPUnit** : activer `@Symfony:risky` + `declare_strict_types` dans `.php-cs-fixer.dist.php`, et `failOnRisky`, `failOnIncomplete`, `failOnSkipped`, `executionOrder="random"` dans `phpunit.dist.xml`.
- **L9 — `composer audit --locked`** : absent de `.castor/qa.php` et de la CI.

---

## 4. Plan d'actions recommandé (par lots)

1. **Lot 1 — Corrections bloquantes Prod & Bugs (H1 à H5, H7)** :
   - Corriger `composer.json` / `config/bundles.php` (`monolog`, `twig`, `nelmio`).
   - Supprimer le routing `sync` dans `config/packages/messenger.yaml`.
   - Résoudre la collision OpenAPI sur `ProblemDetailsSchema`.
   - Corriger `HttpExceptionResolver` / `ProblemType` pour les 4xx (dont `415`).
   - Corriger `./src/Migrations` dans `frankenphp/docker-entrypoint.sh`, `serverVersion=16` dans `compose.yaml`, `POSTGRES_PASSWORD` dans `compose.prod.yaml` et retirer `mercure` anonyme du `Caddyfile`.
2. **Lot 2 — Qualité CI, Tests & Sécurité API (H6, H8, H9, M9–M12)** :
   - Brancher toute la suite QA + `composer audit` + build `frankenphp_prod` dans `.github/workflows/ci.yaml`.
   - Monter PHPStan au niveau `8`/`max` avec `objectManagerLoader`.
   - Implémenter la pagination `PaginatedView` sur `GET /api/users` + headers de sécurité Caddy + compléter `UserControllerTest` et le test de rollback SQL sur `DomainEventDispatcherListener`.
3. **Lot 3 — Cohérence DDD & ADR (H10, H11, M1–M8)** :
   - Introduire les VOs `FirstName`/`LastName` + `Result::combine()` dans les handlers `User` + `ClockInterface`.
   - Renforcer `phparkitect.php` (isolation `Application`, pureté `Shared\Utility`, DTOs Read, règles CQRS).
   - Nettoyer le bruit de config (`AGENTS.md`), basculer Messenger en sérialiseur JSON + `unwrap_exceptions: true`, et mettre à jour ADR-0001 / ADR-0003 / ADR-0004.
