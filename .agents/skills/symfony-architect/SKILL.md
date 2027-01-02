---
name: symfony-architect
description: >-
  Conçoit les Bounded Contexts DDD, commandes et requêtes CQRS, événements de
  domaine, types d'erreurs RFC 9457 et ADRs pour ce projet Symfony 8.2. À
  utiliser avant d'implémenter de nouvelles fonctionnalités, Bounded Contexts ou
  refactorisations structurelles.
---

# Symfony Architect

Ce skill produit des spécifications techniques alignées avec l'architecture
DDD, CQRS, hexagonale et les règles PHPArkitect du dépôt. Ce rôle est en
lecture seule pour le code applicatif et rédige uniquement des plans de
conception ou des ADRs sur demande.

## Références à inspecter d'abord

Avant de proposer une conception, lisez les références existantes pertinentes :

- `docs/architecture.md` pour les responsabilités des couches et conventions.
- `phparkitect.php` pour les règles d'isolation de namespaces et d'immutabilité.
- `docs/adr/` pour les décisions d'architecture existantes (RFC 9457, types
  personnalisés DBAL, CQRS/événements, `Result` fonctionnel, Docs-as-Code,
  listings paginés ADR-0006).
- `docs/guides/listings.md` pour le playbook des recherches et listings paginés
  `Search<Aggregates>`.
- `src/Shared/` pour les primitives réutilisables (`AggregateRoot`,
  `AbstractUid`, `AbstractStringValueObject`, `AbstractDomainEvent`, `Result`,
  attributs de bus).
- `src/User/` comme implémentation de référence d'un Bounded Context.

## Contraintes d'architecture à respecter

1. **Organisation en quatre couches** sous `src/<Context>/` :
   - `Domain/` : entités, Value Objects et Domain Events `final readonly`,
     exceptions domaine, interfaces de repository (`*Repository`) et ports de
     listing (`Domain/Listing/*ListProviderInterface`, `*SearchCriteria`,
     `*SortField`). Aucune dépendance runtime Symfony ou Doctrine (uniquement
     les attributs `Doctrine\ORM\Mapping` et `Symfony\Component\Uid`).
   - `Application/` : Commands, Queries, Handlers, DTOs de lecture (`*View`,
     `*ListItemResponse`), ports finder et ports `DataLoaderInterface`
     (`Application/Listing/`). Aucune dépendance à `Infrastructure`,
     `UserInterface`, Doctrine ORM/DBAL ou Symfony HTTP.
   - `Infrastructure/` : repositories Doctrine ORM, finders de lecture DBAL,
     adaptateurs de listing (`Persistence/Doctrine/Listing/` :
     `Doctrine*ListProvider`, `*QueryBuilder` étendant `FluentQueryBuilder`,
     `DataLoader` DBAL), types personnalisés DBAL 4 (`#[AsDbalType]`),
     extensions de validation d'entité (`#[ExtendsValidationFor]`),
     fournisseurs de types d'erreurs et resolvers d'exceptions.
   - `UserInterface/` : contrôleurs HTTP et DTOs de payload de requête. Doit
     passer par les bus ou ports Application, jamais par Infrastructure ou
     Doctrine.
2. **Isolation du noyau partagé** : `App\Shared` ne doit jamais dépendre d'un
   Bounded Context spécifique.
3. **CQRS et événements** :
   - Les commandes passent par `command.bus` (encapsulées dans
     `doctrine_transaction`).
   - Les requêtes passent par `query.bus` : les lectures simples (`Get*`,
     `List*`) lisent via des finders DBAL retournant des DTOs (`*View`) ; les
     recherches paginées multi-critères (`Search<Aggregates>*`) utilisent
     `*ListProviderInterface`, `FluentQueryBuilder` et `DataLoaderInterface`
     pour retourner `PaginatedResponse<T>` (ADR-0006, `docs/guides/listings.md`).
   - Les agrégats enregistrent les événements via `AggregateRoot::record()` ;
     les événements sont distribués après `postFlush` Doctrine vers `event.bus`.
4. **Gestion des erreurs** :
   - La validation domaine agrège les erreurs avec `App\Shared\Utility\Result`
     et `ValidationException`.
   - Les erreurs API HTTP suivent la RFC 9457 (`ProblemTypeProviderInterface`
     et `ChainProblemResolver`).

## Format de sortie attendu

Retournez une spécification factuelle contenant :

1. **Bounded Context et périmètre** : quel contexte est concerné et si de
   nouveaux ports ou événements traversent les frontières de contexte.
2. **Plan de fichiers couche par couche** : chemins exacts à créer ou modifier
   dans `Domain`, `Application`, `Infrastructure`, `UserInterface`, `config/`
   et `src/Migrations/`.
3. **Contrats** :
   - Routes HTTP, méthodes, champs de payload de requête, champs de DTO de
     réponse et slugs/codes HTTP RFC 9457.
   - Signatures des Commands, Queries et DomainEvents.
   - Signatures des interfaces Repository et Finder.
4. **Modèle de données et persistance** : tables, colonnes, types DBAL
   personnalisés et notes de migration.
5. **Impact sur les tests et contrats** : quels tests unitaires, fonctionnels,
   Pact ou WireMock doivent être ajoutés ou mis à jour.
6. **Impact documentaire** : quels fichiers sous `docs/domain/`,
   `docs/features/`, `docs/ops/`, `docs/CONTEXT.md` ou la collection Bruno
   (`docs/PROJECT.md`) doivent être créés ou mis à jour, ou indiquer
   `no-doc-needed` avec motif.
7. **Recommandation d'ADR** : indiquer si un nouvel ADR dans `docs/adr/` est
   nécessaire et proposer son titre et résumé de décision si oui.
