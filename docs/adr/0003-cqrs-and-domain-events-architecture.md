# ADR-0003 : Séparation des responsabilités Lecture/Écriture (CQRS) et Événements de Domaine

- **Statut** : Accepté
- **Date** : 2026-12-23
- **Stack cible** : PHP 8.5, Symfony 8.2, Symfony Messenger, Doctrine ORM 3.8 / DBAL 4, FrankenPHP
- **Couches impactées** : `Kernel`, `Shared/Domain`, `Shared/Application`, `Shared/Infrastructure`, `*/Domain`, `*/Application`, `*/Infrastructure`, `*/UserInterface`
- **ADR liés** : [ADR-0002 : Types Doctrine auto-configurés pour les Value Objects et Identifiants UUID](0002-doctrine-custom-types-for-value-objects-and-uuids.md)

---

## 1. Contexte & Problème

Dans une application modulaire organisée en **Bounded Contexts (DDD / Architecture Hexagonale)** exposée via plusieurs points d'entrée (API REST / API Platform, contrôleurs Web, commandes CLI, workers asynchrones) :

1. **Les besoins en écriture et en lecture divergent fondamentalement** :
   - L'**écriture** doit protéger les invariants métier, manipuler des agrégats riches (`AggregateRoot`), s'exécuter dans une transaction atomique et déclencher des effets de bord découplés (notifications temps réel, e-mails, projections).
   - La **lecture** doit être rapide, légère, sans hydratation d'entités ni suivi dans l'`UnitOfWork`, et retourner des projections plates et paginées adaptées aux interfaces.
2. **La couche Application doit rester indépendante du mécanisme de transport** : les handlers applicatifs ne doivent pas être couplés directement aux attributs ou interfaces de Symfony Messenger (`#[AsMessageHandler]`, `MessageBusInterface`), et les exceptions métier doivent remonter intactes aux appelants (et non encapsulées dans une exception d'infrastructure).
3. **Les effets de bord ne doivent jamais compromettre la cohérence des données** : un événement de domaine ne doit être publié que si la persistance de l'agrégat réussit, et son exécution (ex. push Mercure, envoi d'e-mail) ne doit pas bloquer ni faire échouer la transaction d'écriture principale.
4. **Exigences de typage strict et de sécurité en mode worker** : les bus doivent exposer des contrats génériques stricts sans fuite de `RepositoryInterface` en sortie du `QueryBus`, séparer l'écriture ORM de la lecture DBAL, et réinitialiser tout état mutable (comme la file d'événements en attente) entre requêtes en mode worker FrankenPHP.

---

## 2. Décision architecturale

Nous adoptons une architecture **CQRS pragmatique (à base de données partagée dans un premier temps) couplée à un bus d'Événements de Domaine**, reposant sur **cinq principes structurants** :

1. **Trois bus spécialisés derrière des ports du `Kernel`** :
   - `CommandBusInterface` (`command.bus`) : intentions d'écriture, **atomiques** (middleware transactionnel), retour `void`.
   - `QueryBusInterface` (`query.bus`) : lectures pures, **synchrones**, sans transaction, retour typé générique `T`.
   - `EventBusInterface` (`event.bus`) : faits métier passés, tolérant 0..N listeners (`allow_no_handlers`), routés en **asynchrone** avec file d'échec (`failed_default`).
2. **Attributs sémantiques propres au `Kernel`** (`#[AsCommandHandler]`, `#[AsQueryHandler]`, `#[AsEventListener]`) auto-configurés vers les tags Messenger correspondants, et déballage propre des exceptions d'enveloppe (`HandlerFailedException`).
3. **Identifiants générés côté appelant pour les commandes de création** : les commandes restent strictement `void` (compatibles avec une exécution asynchrone ultérieure) et reçoivent leur `AggregateRootId` (UUIDv7) en paramètre.
4. **Séparation stricte des modèles et des ports Lecture / Écriture** :
   - Écriture : `RepositoryInterface` du Domaine manipulant des `AggregateRoot` via ORM.
   - Lecture : `*FinderInterface` de la couche Application implémentée par une classe dédiée (DBAL SQL ou projection ORM), retournant **exclusivement des DTOs immuables** (`*View`, `PaginatedView<T>`).
5. **Publication fiable des Événements de Domaine compatible FrankenPHP** : collecte des agrégats insérés, modifiés **et supprimés**, stockage par `spl_object_id()`, implémentation de `ResetInterface`, et garantie transactionnelle via le pattern **Transactional Outbox** (transport `doctrine://` dans la même base de données).

---

## 3. Architecture & Flux

### 3.1. Vue d'ensemble CQRS (Write / Read / Events)

```mermaid
flowchart LR
    subgraph EntryPoints["Points d'entrée (Infrastructure)"]
        API["API Platform\nProviders / Processors"]
        CLI["Commandes CLI"]
        HTTP["Contrôleurs Web"]
    end

    subgraph KernelBus["src/Kernel/Bus (Ports & Adaptateurs)"]
        CB["CommandBusInterface\n→ command.bus\n(doctrine_transaction)"]
        QB["QueryBusInterface\n→ query.bus\n(sync, sans transaction)"]
        EB["EventBusInterface\n→ event.bus\n(async + DLQ)"]
    end

    subgraph WriteSide["Côté Écriture (Write Model)"]
        CH["#[AsCommandHandler]\nCommandHandler"]
        AGG["AggregateRoot\n(invariants + raise())"]
        WREPO["*RepositoryInterface\n→ Doctrine*Repository (ORM)"]
    end

    subgraph ReadSide["Côté Lecture (Read Model)"]
        QH["#[AsQueryHandler]\nQueryHandler"]
        FINDER["*FinderInterface\n→ Dbal*Finder (SQL / DTO)"]
        VIEW["*View / PaginatedView<T>\n(DTO immuable)"]
    end

    subgraph SideEffects["Effets de bord (Async)"]
        DISP["DomainEventDispatcherListener\n(onFlush / postFlush + ResetInterface)"]
        EL["#[AsEventListener]\nEventListener (Mercure, Mail, Projection...)"]
    end

    DB[("Base de données\n(+ table messenger_messages\n= Transactional Outbox)")]

    EntryPoints -->|"dispatch(Command)"| CB
    EntryPoints -->|"ask(Query<T>)"| QB

    CB --> CH
    CH --> AGG
    CH --> WREPO
    WREPO --> DB
    WREPO -.->|"flush"| DISP
    DISP -->|"pullDomainEvents()"| EB
    EB -->|"outbox / async"| DB
    DB -->|"worker consume"| EL

    QB --> QH
    QH --> FINDER
    FINDER -->|"SELECT direct"| DB
    FINDER --> VIEW
    VIEW -.->|"retour typé T"| EntryPoints
```

### 3.2. Séquence d'exécution d'une Commande d'écriture

```mermaid
sequenceDiagram
    participant Caller as API / CLI / Controller
    participant CBus as CommandBus (doctrine_transaction)
    participant Handler as CreateGreetingHandler
    participant Agg as Greeting (AggregateRoot)
    participant ORM as Doctrine ORM / UoW
    participant Disp as DomainEventDispatcherListener
    participant EBus as EventBus (async / Outbox)

    Caller->>CBus: dispatch(CreateGreetingCommand($id, ...))
    Note over CBus: BEGIN TRANSACTION
    CBus->>Handler: __invoke($command)
    Handler->>Agg: Greeting::create($id, ...)
    Agg->>Agg: raise(GreetingWasCreated)
    Handler->>ORM: $repository->add($greeting)
    Note over CBus,ORM: Middleware déclenche flush()
    ORM->>Disp: onFlush() → collecte AggregateRoots (insert/update/delete)
    ORM->>ORM: SQL INSERT / UPDATE / DELETE
    ORM->>Disp: postFlush() → pullDomainEvents()
    Disp->>EBus: dispatch(GreetingWasCreated)
    EBus->>ORM: INSERT messenger_messages (même transaction = Outbox)
    Note over CBus: COMMIT TRANSACTION
    CBus-->>Caller: void (succès)
```

> [!IMPORTANT]
> Si une exception survient dans le `Handler`, lors du `flush()` ou lors du `dispatch()` dans l'outbox, la transaction est entièrement annulée (`ROLLBACK`) : ni l'agrégat ni l'événement ne sont persistés. À l'inverse, dès le `COMMIT`, l'agrégat et l'événement existent ensemble de façon atomique.

---

## 4. Spécification détaillée des composants

### 4.1. Contrats de Bus & Attributs sémantiques (`src/Kernel`)

#### Interfaces marqueurs de messages (`src/Kernel/Bus/Message/`)

```php
// Command.php : Intention d'écriture (sans générique inutile)
interface Command {}

// AsyncCommand.php : Marqueur optionnel pour les commandes routées en asynchrone
interface AsyncCommand extends Command {}

// Query.php : Demande de lecture typée par son type de retour T
/** @template T */
interface Query {}

// Event.php : Marqueur de base dans le Kernel (évite tout couplage du Kernel au Domaine)
interface Event {}
```

> [!NOTE]
> Dans `SharedDomain`, `interface DomainEvent extends Event` (ou un routage Messenger explicite sur `Event::class` / `DomainEvent::class`) assure que `src/Kernel` ne dépend **jamais** de `src/Business`, respectant ainsi `deptrac.yaml`.

#### Ports de Bus (`src/Kernel/Bus/`)

- **`CommandBusInterface`** : `public function dispatch(Command $command): void;`
- **`QueryBusInterface`** :
  ```php
  /**
   * @template T
   * @param Query<T> $query
   * @return T
   */
  public function ask(Query $query): mixed;
  ```
- **`EventBusInterface`** : `public function dispatch(Event $event): void;`.

#### Attributs sémantiques (`src/Kernel/Attribute/`)

```php
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsCommandHandler {}

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsQueryHandler {}

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsEventListener
{
    public function __construct(
        public int $priority = 0,
        public ?string $fromTransport = null,
    ) {
    }
}
```

Auto-configurés dans `Kernel::build(ContainerBuilder $container)` via `registerAttributeForAutoconfiguration()` :
- `AsCommandHandler` → tag `messenger.message_handler` avec `['bus' => 'command.bus']`
- `AsQueryHandler` → tag `messenger.message_handler` avec `['bus' => 'query.bus']`
- `AsEventListener` → tag `messenger.message_handler` avec `['bus' => 'event.bus', 'priority' => $attr->priority, ...]`

#### Adaptateurs Messenger (`src/Kernel/Bus/Adapter/Messenger/`)

1. **Injection explicite du bus cible** via `#[Autowire(service: 'command.bus')]` (resp. `'query.bus'`, `'event.bus'`) plutôt que de dépendre implicitement du nom du paramètre constructeur (`$commandBus`).
2. **Déballage robuste de `HandlerFailedException`** (pour `CommandBus` et `QueryBus`, qui ont exactement 1 handler) :
   ```php
   private function unwrapException(HandlerFailedException $e): \Throwable
   {
       $wrapped = $e->getWrappedExceptions();

       if (1 === \count($wrapped)) {
           $first = reset($wrapped);

           return $first instanceof HandlerFailedException
               ? $this->unwrapException($first)
               : $first;
       }

       return $e;
   }
   ```
   Sur `MessengerEventBus`, un événement pouvant déclencher **plusieurs** listeners (en mode synchrone ou test), on ne masque pas les autres échecs si `\count($wrapped) > 1` : on relance l'exception `HandlerFailedException` complète si plusieurs listeners ont échoué.

---

### 4.2. Configuration des Bus & Transports (`config/packages/messenger.php`)

| Bus | Middlewares spécifiques | Comportement handlers | Routage par défaut |
|---|---|---|---|
| `command.bus` *(default)* | `doctrine_transaction` (optionnel : `validation`) | Exactement 1 handler requis | `Command::class` → `sync`, `AsyncCommand::class` → `async` |
| `query.bus` | Aucun middleware transactionnel | Exactement 1 handler requis | `Query::class` → `sync` |
| `event.bus` | `allow_no_handlers: true`, `allow_no_senders: true` | 0..N handlers autorisés | `Event::class` → `async` |

Transports :
- `sync` : `sync://`
- `async` : `env('MESSENGER_TRANSPORT_DSN')` (par défaut `doctrine://default?queue_name=async` pour bénéficier du **Transactional Outbox** sans infrastructure supplémentaire ; `in-memory://` en environnement `test` si souhaité, ou `sync://` selon les suites de tests).
- `failed_default` (`failure_transport`) : `doctrine://default?queue_name=failed_default` (Dead Letter Queue inspectable et rejouable via `messenger:failed:show` / `messenger:failed:retry`).

---

### 4.3. Côté Écriture (Write Model)

- **Commandes (`Application/Command/*Command.php`)** :
  - Classes `final readonly` immuables, nommées à l'impératif (`CreateGreetingCommand`, `PublishGreetingCommand`).
  - Contiennent uniquement des primitives ou des Value Objects simples (sérialisables facilement si la commande devient asynchrone).
  - Pour une création, l'appelant génère l'identifiant (`$id = $uuidFactory->generate(GreetingId::class)`) et le passe dans `CreateGreetingCommand($id, $message, $authorEmail)`.
- **Handlers de Commande (`Application/Command/*Handler.php`)** :
  - Annotés `#[AsCommandHandler]`, `final readonly`, méthode unique `__invoke(XxxCommand $command): void`.
  - Orchestrent uniquement : validation/construction des Value Objects, chargement ou création de l'agrégat, appel des méthodes métier de l'agrégat, persistance via `*RepositoryInterface::add()`.
  - **Ne doivent jamais appeler `$em->flush()`** : la transaction du `command.bus` s'en charge atomiquement.
- **Agrégats & Événements (`Domain/`)** :
  - Héritent de `AggregateRoot` (trait `RecordsDomainEvents` : `raise(DomainEvent $event)`, `pullDomainEvents(): list<DomainEvent>`, `eraseRecordedDomainEvents()`).
  - Les méthodes métier (`Greeting::create()`, `Greeting::publish()`) valident les invariants et enregistrent les événements métier (`GreetingWasCreated`, `GreetingWasPublished`).
- **Repositories d'écriture (`Domain/*RepositoryInterface.php`)** :
  - Contrat minimal orienté agrégat uniquement : `add(Greeting $greeting): void`, `ofId(GreetingId $id): ?Greeting` (ou `get(GreetingId $id): Greeting` levant une exception métier `GreetingNotFoundException`), `remove(Greeting $greeting): void`.
  - N'étend **plus** un `RepositoryInterface` de pagination/QueryBuilder générique destiné aux listes !

---

### 4.4. Événements de Domaine & Publication fiable

#### Structure des Événements (`Shared/Domain/Event/`)

- `interface DomainEvent extends Event` (pas de `@template T` inutile).
- `abstract readonly class AbstractDomainEvent implements DomainEvent` :
  - `public EventId $eventId`
  - `public AggregateRootId $aggregateId`
  - `public \DateTimeImmutable $occurredOn`
  - `abstract public static function eventName(): string;` (ex. `'greeting.created'`, `'greeting.published'`).
- Les payloads d'événements doivent être **auto-suffisants et sérialisables** (types scalaires, `DateTimeImmutable`, Enums, Value Objects simples) afin de supporter le transport asynchrone sans dépendre de l'état courant en base de données.

#### Collecte & Dispatch (`DomainEventDispatcherListener`)

Exigences d'implémentation :

1. **Collecter les trois opérations UnitOfWork dans `onFlush`** :
   - `getScheduledEntityInsertions()`
   - `getScheduledEntityUpdates()`
   - `getScheduledEntityDeletions()`
2. **Dédoublonnage sûr par `spl_object_id($entity)`** :
   - Stocker dans `/** @var array<int, AggregateRoot> */ private array $aggregateRoots = [];` indexé par `spl_object_id($entity)`.
   - Évite `array_unique(..., \SORT_REGULAR)` qui plante sur les graphes d'entités circulaires.
3. **Purge garantie & compatibilité FrankenPHP (`ResetInterface`)** :
   - Implémenter `Symfony\Contracts\Service\ResetInterface` (`public function reset(): void { $this->aggregateRoots = []; }`) pour garantir l'absence de fuite d'état entre requêtes en mode worker FrankenPHP.
   - Dans `postFlush()`, copier et vider `$this->aggregateRoots = []` **avant** la boucle de dispatch (en `try/finally` ou copie locale), afin qu'une exception ou un flush récursif déclenché par un listener ne redispatche jamais les mêmes agrégats deux fois.

---

### 4.5. Côté Lecture (Read Model)

- **Queries (`Application/Query/*Query.php`)** :
  - Classes `final readonly` implémentant `Query<TResult>`, nommées en intention de lecture (`FindGreetingQuery`, `ListGreetingsQuery`, `GetGreetingStatisticsQuery`).
  - Exemple : `/** @implements Query<PaginatedView<GreetingView>> */ final readonly class ListGreetingsQuery implements Query`.
- **Read Models / Views (`Application/Query/*View.php`)** :
  - DTOs `final readonly` plats et sérialisables (`GreetingView`, `GreetingStatisticsView`, `PaginatedView<T>`).
  - Contiennent uniquement des primitives, dates ou Enums nécessaires à l'affichage (pas d'entités Doctrine, pas de proxys lazy).
- **Finders dédiés (`Application/Query/*FinderInterface.php` + `Infrastructure/Persistence/Doctrine/Finder/Dbal*Finder.php`)** :
  - **Totalement séparés** de `DoctrineGreetingRepository` !
  - Exécutent des requêtes SQL optimisées via `Doctrine\DBAL\Connection` (ou DQL `SELECT NEW ...`) sans charger d'entités dans l'`EntityManager`.
  - Retournent directement `?GreetingView`, `PaginatedView<GreetingView>`, `GreetingStatisticsView` (**jamais** `RepositoryInterface` ni `QueryBuilder`).
- **Handlers de Query (`Application/Query/*Handler.php`)** :
  - Annotés `#[AsQueryHandler]`, `final readonly`, délèguent au `*FinderInterface` et retournent le type exact `T` déclaré par la `Query<T>`.

---

## 5. Options considérées & Arbitrages

### 5.1. Retour des Commandes : `void` + ID fourni par l'appelant vs retour d'ID

| Option | Avantages | Inconvénients | Décision |
|---|---|---|---|
| `CommandBus::dispatch(): mixed` (retourne l'ID généré) | Simple en synchrone | Casse CQS strict, incompatible avec les `AsyncCommand`, pousse à faire retourner des entités par les commandes | Rejetée |
| **`CommandBus::dispatch(): void` + `AggregateRootId` (UUIDv7) généré par l'appelant** | CQS pur, compatible sync **et** async, l'API/CLI connaît immédiatement l'ID pour retourner `201 Created` + `Location` | L'appelant injecte `UuidFactoryInterface` pour les commandes de création | **Retenue** |

### 5.2. Séparation Repository (Write) vs Finder (Read)

| Option | Avantages | Inconvénients | Décision |
|---|---|---|---|
| Classe unique combinant Write ORM et Read DTO | Moins de fichiers | Mélange ORM/entités et projections DTO ; risque de fuiter un repository ou un QueryBuilder hors du `QueryBus` | Rejetée |
| **Séparation stricte `Doctrine*Repository` (Write ORM) + `Dbal*Finder` (Read SQL/DTO)** | Performances optimales en lecture (zéro hydratation ORM), frontière CQRS nette, évolution indépendante vers des vues matérialisées ou ElasticSearch | Une classe supplémentaire par Bounded Context | **Retenue** |

### 5.3. Collecte des Événements de Domaine : Listener Doctrine vs Middleware Messenger

| Option | Avantages | Inconvénients | Décision |
|---|---|---|---|
| Publication manuelle dans chaque `CommandHandler` | Explicite | Risque d'oubli, duplication dans chaque handler, déclenchement avant `flush()` | Rejetée |
| **`DomainEventDispatcherListener` (`onFlush` + `postFlush` + `ResetInterface`) + transport `doctrine://`** | Automatique sur tous les agrégats, atomique avec la transaction DB (Transactional Outbox gratuit), couvre aussi les modifications hors bus | Nécessite rigueur sur `ResetInterface` (FrankenPHP) et gestion des entités dont aucun champ scalaire n'a changé | **Retenue** |
| Middleware dédié `DispatchDomainEventsMiddleware` sur `command.bus` (collecteur injecté dans les repositories) | Zéro dépendance aux événements internes Doctrine, contrôle fin après `COMMIT` | Nécessite un collector explicite branché sur chaque repository | Alternative viable si migration hors ORM |

---

## 6. Conséquences & Stratégie de tests

### Conséquences positives
- Découplage total entre les points d'entrée (API Platform, CLI, Web) et les cas d'usage applicatifs.
- Atomicité garantie sur toutes les écritures sans aucun `flush()` manuel dans les handlers.
- Zéro fuite d'état en mode worker FrankenPHP grâce à `ResetInterface` et au dédoublonnage `spl_object_id()`.
- Zéro erreur PHPStan sur les bus et les queries grâce aux contrats génériques propres (`Query<T>`).
- Lectures rapides et indépendantes du modèle objet d'écriture.

### Points de vigilance
- **Modifications sans changement de propriété Doctrine** : si une méthode d'agrégat lève un `DomainEvent` sans modifier aucune colonne mappée par Doctrine, l'`UnitOfWork` ne la placera pas dans `getScheduledEntityUpdates()`. Il faut soit modifier un état (ex. `updatedAt` / version), soit collecter explicitement l'agrégat via un service collector en complément.
- **Broker externe (RabbitMQ / Redis / SQS)** : si le transport `async` quitte `doctrine://` pour un broker externe, le dispatch dans `postFlush()` (avant `COMMIT`) expose au risque d'événements fantômes en cas de rollback au commit. Il faudra alors soit conserver un transport Outbox Doctrine relayé vers le broker, soit déplacer le dispatch après commit.
- **Sérialisation des événements asynchrones** : les classes d'événements transitant par `async` doivent rester rétrocompatibles lors des déploiements (éviter de renommer/supprimer des propriétés sans stratégie de versioning).

### Stratégie de tests

1. **Tests unitaires des adaptateurs de Bus (`tests/Kernel/Bus/`)** :
   - Dispatch nominal (`Command`, `Query` avec retour `HandledStamp`, `Event`).
   - Déballage de `HandlerFailedException` simple et imbriquée, et conservation de l'exception agrégée sur `EventBus` si plusieurs listeners échouent.
2. **Tests unitaires des Handlers (`tests/Business/Contexts/*/Application/`)** :
   - Zéro boot de Kernel : injection directe de mocks/fakes (`InMemory*Repository`, `MockClock`, `FakerUuidFactory`).
   - Vérification des invariants, des appels repository et des `DomainEvent` enregistrés sur l'agrégat via `pullDomainEvents()`.
3. **Tests unitaires de `DomainEventDispatcherListener`** :
   - Couvrir `Insertions`, `Updates`, **`Deletions`**, absence d'événements, réinitialisation après `postFlush()`, réinitialisation via `reset()` après exception, et non-duplication sur objets avec références circulaires.
4. **Tests d'intégration du câblage réel (`KernelTestCase`)** :
   - Vérifier que `#[AsCommandHandler]`, `#[AsQueryHandler]` et `#[AsEventListener]` sont bien routés sur leurs bus respectifs (en s'inspirant du prototype `.draft/testsSpy/Kernel/Bus/BusWiringTest.php`).
   - Vérifier que `command.bus` effectue un `ROLLBACK` complet sur exception et **ne dispatche aucun événement** lorsque la transaction échoue.

---

## Pistes d'évolution

1. **Observabilité & Traçabilité (`CorrelationIdStamp` / `CausationIdStamp`)** : ajouter un middleware Messenger sur les trois bus propageant un identifiant de corrélation entre la requête HTTP/CLI, la `Command` et les `DomainEvent` asynchrones générés (indispensable pour le suivi distribué dans les logs).
2. **Middleware de validation sur `command.bus`** : activer le middleware `validation` de Messenger si vous utilisez des attributs Symfony Validator sur vos commandes pour rejeter les payloads structurellement invalides avant même l'entrée dans le Handler (en complément des invariants métier dans les Value Objects / Agrégats).
3. **Gestion de la reconnexion BDD dans les workers (`doctrine_ping_connection` / `doctrine_close_connection`)** : ajouter ces middlewares Messenger sur les bus traitant des messages asynchrones afin d'éviter les erreurs `MySQL/PostgreSQL server has gone away` sur les workers longue durée.
4. **Projections matérialisées asynchrones** : lorsque certaines requêtes de lecture deviennent coûteuses (statistiques agrégées, recherche plein texte), créer une table de lecture dédiée alimentée par un `#[AsEventListener]` écoutant les `DomainEvent`, sans aucune modification du côté Écriture ni des contrats de `Query`.

---

## Références dans le dépôt

- [messenger.yaml](../../config/packages/messenger.yaml) et [Kernel.php](../../src/Kernel.php)
- [CommandBusInterface.php](../../src/Shared/Application/Bus/CommandBusInterface.php) / [QueryBusInterface.php](../../src/Shared/Application/Bus/QueryBusInterface.php) / [EventBusInterface.php](../../src/Shared/Application/Bus/EventBusInterface.php)
- [MessengerCommandBus.php](../../src/Shared/Infrastructure/Bus/Messenger/MessengerCommandBus.php) / [MessengerQueryBus.php](../../src/Shared/Infrastructure/Bus/Messenger/MessengerQueryBus.php) / [MessengerEventBus.php](../../src/Shared/Infrastructure/Bus/Messenger/MessengerEventBus.php)
- [AsCommandHandler.php](../../src/Shared/Application/Bus/Attribute/AsCommandHandler.php) / [AsQueryHandler.php](../../src/Shared/Application/Bus/Attribute/AsQueryHandler.php) / [AsEventListener.php](../../src/Shared/Application/Bus/Attribute/AsEventListener.php)
- [AggregateRoot.php](../../src/Shared/Domain/Aggregate/AggregateRoot.php) / [AbstractDomainEvent.php](../../src/Shared/Domain/Event/AbstractDomainEvent.php)
- [DomainEventDispatcherListener.php](../../src/Shared/Infrastructure/Doctrine/DomainEventDispatcherListener.php)
- [CreateUserCommand.php](../../src/User/Application/Command/CreateUserCommand.php) / [CreateUserHandler.php](../../src/User/Application/Command/CreateUserHandler.php) / [ListUsersQuery.php](../../src/User/Application/Query/ListUsersQuery.php) / [DbalUserFinder.php](../../src/User/Infrastructure/Persistence/Doctrine/Finder/DbalUserFinder.php)
