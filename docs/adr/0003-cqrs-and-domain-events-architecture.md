# ADR-0003 : Séparation des responsabilités Lecture/Écriture (CQRS) et Événements de Domaine

**Statut** : Accepté<br>
**Date** : 2026-12-23<br>
**Stack cible** : PHP 8.5, Symfony 8.2, Symfony Messenger, Doctrine ORM 3.8 / DBAL 4, FrankenPHP, PHPArkitect<br>
**Couches impactées** : `Kernel`, `Shared/Domain`, `Shared/Application`, `Shared/Infrastructure`, `*/Domain`, `*/Application`, `*/Infrastructure`, `*/UserInterface`<br>
**ADR liés** :

- [ADR-0002 : Types Doctrine DBAL 4 autoconfigurés pour les Value Objects et UUID](0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0004 : Gestion explicite des erreurs (Result) et Value Objects validés](0004-functional-error-handling-result-and-validated-value-objects.md)
- [ADR-0006 : Conception des listings paginés et recherche multi-critères](0006-paginated-listings-and-search-architecture.md)

---

## 1. Contexte et problème

Dans une application modulaire organisée en Bounded Contexts (DDD et Architecture Hexagonale) exposée via plusieurs points d'entrée (contrôleurs HTTP, commandes CLI, workers asynchrones) :

1. **Les besoins en écriture et en lecture divergent** :
   - L'écriture protège les invariants métier, manipule des agrégats riches (`AggregateRoot`), s'exécute dans une transaction atomique et déclenche des effets de bord découplés.
   - La lecture doit rester légère, sans hydratation d'entités ni suivi dans l'`UnitOfWork`, et retourner des projections plates et paginées adaptées aux interfaces.
2. **La couche Application doit rester indépendante du transport** : les handlers applicatifs ne doivent pas dépendre directement des attributs ou interfaces de Symfony Messenger (`#[AsMessageHandler]`, `MessageBusInterface`), et les exceptions métier doivent remonter sans enveloppe d'infrastructure (`HandlerFailedException`).
3. **Les effets de bord ne doivent pas compromettre la cohérence des données** : un événement de domaine ne doit être publié que si la persistance de l'agrégat réussit, et son traitement asynchrone ne doit pas bloquer la transaction d'écriture.
4. **Exigences de typage statique et de sécurité en mode worker** : les bus exposent des contrats génériques stricts (`Query<T>`) sans fuiter de repository ou de `QueryBuilder`, et tout état mutable en mémoire doit être réinitialisé entre requêtes sous FrankenPHP.

---

## 2. Décision

Nous adoptons une architecture **CQRS pragmatique à base de données partagée, couplée à un bus d'Événements de Domaine**, reposant sur cinq principes :

### 2.1. Trois bus spécialisés derrière des ports `Shared/Application`

| Port (`src/Shared/Application/Bus/`) | Bus Messenger | Middlewares et comportement | Retour | Routage (`config/packages/messenger.yaml`) |
| --- | --- | --- | --- | --- |
| `CommandBusInterface` | `command.bus` *(défaut)* | `doctrine_transaction`, 1 handler requis | `void` | Synchrone par défaut ; `AsyncCommand` vers `async` |
| `QueryBusInterface` | `query.bus` | Aucun middleware transactionnel, 1 handler requis | `T` (`Query<T>`) | Synchrone (non routé) |
| `EventBusInterface` | `event.bus` | `default_middleware: allow_no_handlers`, 0..N listeners | `void` | `DomainEvent` vers `async` (DLQ : `failed_default`) |

Les adaptateurs `MessengerCommandBus`, `MessengerQueryBus` et `MessengerEventBus` (`src/Shared/Infrastructure/Bus/Messenger/`) injectent explicitement leur bus cible via `#[Autowire(service: '...')]`. `MessengerCommandBus` et `MessengerQueryBus` déballent `HandlerFailedException` pour laisser remonter l'exception métier d'origine ; `MessengerEventBus` conserve `HandlerFailedException` lorsque plusieurs listeners échouent simultanément.

### 2.2. Attributs sémantiques autoconfigurés

La couche Application utilise trois attributs dédiés dans `src/Shared/Application/Bus/Attribute/`, enregistrés dans `src/Kernel.php` via `registerAttributeForAutoconfiguration()` :

- `#[AsCommandHandler]` : ajoute le tag `messenger.message_handler` sur `command.bus`.
- `#[AsQueryHandler]` : ajoute le tag `messenger.message_handler` sur `query.bus`.
- `#[AsEventListener(priority: 0, fromTransport: null)]` : ajoute le tag `messenger.message_handler` sur `event.bus`.

### 2.3. Vue d'ensemble des flux

```mermaid
flowchart LR
    subgraph EntryPoints["Points d'entrée (UserInterface)"]
        HTTP["Contrôleurs HTTP"]
        CLI["Commandes CLI"]
    end

    subgraph SharedBus["Shared/Application/Bus & Infrastructure/Bus"]
        CB["CommandBusInterface\ncommand.bus (doctrine_transaction)"]
        QB["QueryBusInterface\nquery.bus (sync)"]
        EB["EventBusInterface\nevent.bus (async + DLQ)"]
    end

    subgraph WriteSide["Côté Écriture (Write Model)"]
        CH["#[AsCommandHandler]\nCreateUserHandler"]
        AGG["AggregateRoot\nUser (invariants + raise)"]
        WREPO["UserRepository\n-> Doctrine ORM"]
    end

    subgraph ReadSide["Côté Lecture (Read Model)"]
        QH["#[AsQueryHandler]\nListUsersHandler"]
        FINDER["UserFinderInterface\n-> DbalUserFinder (SQL / DTO)"]
        VIEW["UserView / PaginatedResponse<T>\n(DTO immuable)"]
    end

    subgraph SideEffects["Effets de bord (Async)"]
        DISP["DomainEventDispatcherListener\n(onFlush / postFlush / onClear + ResetInterface)"]
        EL["#[AsEventListener]\nEventListener"]
    end

    DB[("PostgreSQL\n(+ messenger_messages\n= Transactional Outbox)")]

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

### 2.4. Séparation stricte Écriture / Lecture et Transactional Outbox

- **Commandes et écriture** :
  - Les commandes (`final readonly` implémentant `Command` ou `AsyncCommand`) retournent toujours `void`. Pour une création (ex. `CreateUserCommand`), l'appelant génère l'identifiant UUIDv7 (`UserId`) en amont et le transmet à la commande.
  - Les handlers de commande n'appellent jamais `$entityManager->flush()` : le middleware `doctrine_transaction` de `command.bus` gère la transaction et le flush atomiquement.
  - Les repositories du Domaine (`src/<Context>/Domain/Repository/`) manipulent uniquement des agrégats et ne fournissent pas de projections de liste.
- **Queries et lecture** :
  - Les queries (`final readonly` implémentant `Query<T>`) retournent exclusivement des DTOs immuables (`UserView`, `PaginatedResponse<T>`).
  - Les finders dédiés (`UserFinderInterface` implémenté par `DbalUserFinder`) exécutent des requêtes SQL via Doctrine DBAL pour les lectures unitaires ou simples, sans charger d'entités dans l'`EntityManager`.
  - Les recherches et listings paginés multi-critères suivent le modèle `ListProviderInterface` + `FluentQueryBuilder` + `DataLoaderInterface` défini dans [ADR-0006](0006-paginated-listings-and-search-architecture.md).
- **Collecte et publication des événements de domaine (`DomainEventDispatcherListener`)** :
  - Écoute `Events::onFlush`, `Events::postFlush` et `Events::onClear`, et implémente `Symfony\Contracts\Service\ResetInterface` pour garantir l'absence de fuite d'état entre requêtes en mode worker FrankenPHP.
  - Dans `onFlush()`, réinitialise la liste d'attente puis collecte les `AggregateRoot` insérés, mis à jour, supprimés ainsi que ceux présents dans `getIdentityMap()` ayant des événements enregistrés (`hasRecordedDomainEvents()`), indexés par `spl_object_id()`.
  - Dans `postFlush()`, copie puis vide la liste avant de dispatcher chaque `DomainEvent` sur `event.bus`.
  - Le transport `async` utilise `doctrine://` (et `in-memory://` sous `when@test`), ce qui écrit les événements dans `messenger_messages` au sein de la même transaction SQL que l'agrégat (pattern **Transactional Outbox**).

```mermaid
sequenceDiagram
    participant Caller as Controller / CLI
    participant CBus as CommandBus (doctrine_transaction)
    participant Handler as CreateUserHandler
    participant Agg as User (AggregateRoot)
    participant ORM as Doctrine ORM / UoW
    participant Disp as DomainEventDispatcherListener
    participant EBus as EventBus (async / Outbox)

    Caller->>CBus: dispatch(CreateUserCommand($id, ...))
    Note over CBus: BEGIN TRANSACTION
    CBus->>Handler: __invoke($command)
    Handler->>Agg: User::register($id, ...)
    Agg->>Agg: raise(UserWasRegistered)
    Handler->>ORM: $repository->save($user)
    Note over CBus,ORM: Middleware déclenche flush()
    ORM->>Disp: onFlush() -> collecte AggregateRoots
    ORM->>ORM: SQL INSERT / UPDATE / DELETE
    ORM->>Disp: postFlush() -> pullDomainEvents()
    Disp->>EBus: dispatch(UserWasRegistered)
    EBus->>ORM: INSERT messenger_messages (même transaction)
    Note over CBus: COMMIT TRANSACTION
    CBus-->>Caller: void
```

!!! warning "Atomicité Outbox"
    Si une exception survient dans le handler, lors du `flush()` ou lors de l'insertion dans `messenger_messages`, la transaction est annulée (`ROLLBACK`) : ni l'agrégat ni l'événement ne sont persistés.

---

## 3. Conséquences

### Positives

- Découplage complet entre les points d'entrée HTTP/CLI et les cas d'usage applicatifs, vérifié par PHPArkitect.
- Atomicité garantie sur les écritures sans aucun `flush()` manuel dans les handlers.
- Absence de fuite d'état en mode worker FrankenPHP grâce à `ResetInterface`, `onClear` et l'indexation par `spl_object_id()`.
- Typage statique strict vérifié par PHPStan niveau `max` sur les queries (`Query<T>`) et les vues retournées.
- Lectures DBAL indépendantes du modèle objet d'écriture.

### Négatives / Coûts

- Séparation explicite entre `*Repository` (écriture ORM) et `*Finder` (lecture DBAL), ce qui ajoute une classe et une interface dédiées par Bounded Context.
- L'appelant d'une commande de création doit générer l'identifiant UUIDv7 en amont (via `IdGenerator` ou `UserId::generate()`).

### Risques et mitigations

- **Migration future vers un broker externe (RabbitMQ, Redis, SQS)** : un dispatch dans `postFlush()` avant le `COMMIT` exposerait à des événements publiés malgré un rollback final. Mitigation : conserver le transport Doctrine comme table Outbox relayée vers le broker, ou déplacer le dispatch après `COMMIT`.
- **Évolution du schéma des événements asynchrones** : les classes `DomainEvent` transitant dans `messenger_messages` doivent rester rétrocompatibles lors des déploiements (privilégier des payloads scalaires ou Value Objects simples et éviter les suppressions de propriétés sans versioning).

---

## 4. Alternatives envisagées

- **Retourner l'identifiant créé depuis `CommandBusInterface::dispatch()`** : rejeté car cela rompt la séparation CQS, empêche de router une commande en asynchrone (`AsyncCommand`) et encourage le retour d'entités depuis les commandes.
- **Classe unique combinant écriture ORM et lecture DTO** : rejetée car elle mélange l'hydratation d'agrégats et les projections plates, avec un risque de fuiter un repository ou un `QueryBuilder` hors du `QueryBus`.
- **Publication manuelle des événements dans chaque `CommandHandler`** : rejetée en raison du risque d'oubli et de duplication dans chaque cas d'usage.

---

## 5. Pistes d'évolution

- **Traçabilité distribuée** : ajouter un middleware Messenger propageant un `CorrelationIdStamp` entre la requête HTTP, la commande et les événements asynchrones.
- **Reconnexion base de données dans les workers longue durée** : activer les middlewares `doctrine_ping_connection` et `doctrine_close_connection` si des workers asynchrones tournent en continu.
- **Projections matérialisées** : alimenter des tables de lecture dédiées via des `#[AsEventListener]` lorsque des requêtes analytiques deviennent coûteuses, sans modifier les contrats de `Query`.

---

## Références dans le dépôt

- Configuration et câblage : `config/packages/messenger.yaml`, `src/Kernel.php`
- Ports et attributs : `src/Shared/Application/Bus/Command.php`, `AsyncCommand.php`, `Query.php`, `CommandBusInterface.php`, `QueryBusInterface.php`, `EventBusInterface.php`, `src/Shared/Application/Bus/Attribute/`
- Adaptateurs Messenger : `src/Shared/Infrastructure/Bus/Messenger/MessengerCommandBus.php`, `MessengerQueryBus.php`, `MessengerEventBus.php`
- Agrégats et événements : `src/Shared/Domain/Aggregate/AggregateRoot.php`, `src/Shared/Domain/Event/DomainEvent.php`, `AbstractDomainEvent.php`, `src/Shared/Infrastructure/Doctrine/DomainEventDispatcherListener.php`
- Exemple `User` : `src/User/Application/Command/CreateUserCommand.php`, `CreateUserHandler.php`, `src/User/Application/Query/ListUsersQuery.php`, `UserFinderInterface.php`, `src/User/Infrastructure/Persistence/Doctrine/Finder/DbalUserFinder.php`
