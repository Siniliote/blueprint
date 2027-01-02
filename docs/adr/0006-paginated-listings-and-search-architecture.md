# ADR-0006 : Conception des listings paginés et recherche multi-critères

**Statut** : Accepté<br>
**Date** : 2026-12-27<br>
**Stack cible** : PHP 8.5, Symfony 8.2, Doctrine ORM 3.8 / DBAL 4, PHPStan max, PHPArkitect<br>
**Couches impactées** : `Shared/Domain/Pagination`, `Shared/Application/Pagination`, `Shared/Application/DataLoader`, `Shared/Infrastructure/Persistence/Doctrine`, `*/Domain/Listing`, `*/Application`, `*/Infrastructure/Persistence/Doctrine/Listing`, `*/UserInterface/Http`<br>
**ADR liés** :

- [ADR-0002 : Types Doctrine DBAL 4 autoconfigurés pour les Value Objects et UUID](0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0003 : Séparation des responsabilités Lecture/Écriture (CQRS) et Événements de Domaine](0003-cqrs-and-domain-events-architecture.md)

---

## 1. Contexte et problème

L'application expose des endpoints de recherche et de listing paginé combinant filtres dynamiques, recherche texte, tri multi-champs, pagination et filtrage de périmètre de sécurité côté serveur.

[ADR-0003](0003-cqrs-and-domain-events-architecture.md) préconise des lectures directes en SQL via DBAL (`*Finder`) pour les vues simples (`GetUserQuery`, `ListUsersQuery`). Pour des listings riches et nombreux, écrire et maintenir des requêtes SQL DBAL manuelles avec construction dynamique de clauses `WHERE`, `JOIN`, `ORDER BY` et `COUNT` duplique le mapping déjà porté par les agrégats et augmente le coût de maintenance.

Le choix porte sur la manière de structurer les listings paginés tout en préservant :

1. Les frontières DDD et l'isolation stricte entre Bounded Contexts vérifiées par `phparkitect.php`.
2. La délégation du filtrage, du tri et de la pagination à PostgreSQL.
3. L'absence de requêtes N+1 lors du chargement des données hors-agrégat.
4. L'uniformité des contrats HTTP et des conventions de nommage sur l'ensemble des Bounded Contexts.

---

## 2. Décision

### 2.1. Deux modes de lecture complémentaires

Les requêtes (`query.bus`) utilisent deux adaptateurs de lecture selon le cas d'usage :

| Cas d'usage | Port | Adaptateur | Retour du port |
| --- | --- | --- | --- |
| Lecture unitaire ou liste simple sans filtres dynamiques (`Get*`, `List*`) | `<Aggregate>FinderInterface` (`Application/Query/`) | `Dbal<Aggregate>Finder` (Doctrine DBAL) | DTO plat (`<Aggregate>View`) |
| Recherche / listing paginé avec filtres, tri et périmètre sécurité (`Search<Aggregate>s`) | `<Aggregate>ListProviderInterface` (`Domain/Listing/`) | `Doctrine<Aggregate>ListProvider` + `<Aggregate>QueryBuilder` (Doctrine ORM) | `PaginatedResult<<Aggregate>>` |

`PaginatedResponse<T>` (`src/Shared/Application/Pagination/PaginatedResponse.php`) devient le contrat de sortie paginé unique (`{ items, total }`), en remplacement de `PaginatedView<T>`.

### 2.2. Chaîne de responsabilité d'un listing `Search<Aggregate>s`

```mermaid
flowchart LR
    HTTP["POST /api/<aggregates>/search"]
    CTRL["Search<Aggregate>sController\n(UserInterface/Http)"]
    BUS["QueryBusInterface\n(query.bus)"]
    HANDLER["Search<Aggregate>sQueryHandler\n(Application/Query)"]
    PORT["<Aggregate>ListProviderInterface\n(Domain/Listing)"]
    PROVIDER["Doctrine<Aggregate>ListProvider\n(Infrastructure)"]
    QB["<Aggregate>QueryBuilder\nextends FluentQueryBuilder"]
    DL["DataLoaderInterface\n(batch DBAL)"]
    RESP["PaginatedResponse<T>\n{ items, total }"]

    HTTP --> CTRL
    CTRL -->|"Search<Aggregate>sQuery"| BUS
    BUS --> HANDLER
    HANDLER -->|"Criteria + Page + Sort"| PORT
    PORT --> PROVIDER
    PROVIDER -->|"new QueryBuilder par appel"| QB
    QB -->|"PaginatedResult<Aggregate>"| HANDLER
    HANDLER -->|"preload(ids)"| DL
    DL -->|"resolve(id)"| HANDLER
    HANDLER --> RESP
```

1. **Port Domaine (`Domain/Listing/`)** : `<Aggregate>ListProviderInterface` expose une méthode unique `search(<Aggregate>SearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult`. Les critères (`<Aggregate>SearchCriteria`) et la liste blanche de tri (`<Aggregate>SortField`, enum string) résident dans le Domaine.
2. **Socle technique isolé (`Infrastructure/Persistence/Doctrine/`)** : `FluentQueryBuilder<TEntity>` gère les jointures idempotentes (`ensureJoin`), l'échappement `LIKE`, le tri sur liste blanche avec `NULLS LAST` explicite et la pagination avec tie-breaker déterministe (`id ASC`). Chaque `<Aggregate>QueryBuilder` étend `FluentQueryBuilder`, porte `#[Exclude]` (jamais enregistré dans le conteneur DI) et est instancié à neuf par appel à `search()`.
3. **Préchargement hors-agrégat (`Application/DataLoader/`)** : toute donnée d'affichage externe à l'agrégat (métadonnées calculées, compteurs, libellés externes) est chargée en une requête batch via un adaptateur implémentant `DataLoaderInterface` (`preload($ids)` puis `resolve($id)`), plutôt que par chargement paresseux.
4. **Périmètre de sécurité serveur** : le contrôleur transmet l'`AuthenticatedSubject` à la Query ; le handler traduit les contraintes de périmètre dans le `SearchCriteria`, et le `ListProvider` les applique en premier sur le `QueryBuilder`.
5. **Conventions uniformes** :
   - Préfixe au pluriel `Search<Aggregate>s*` pour le contrôleur, la query, le handler et les payloads (`SearchUsersController`, `SearchUsersQuery`, `SearchUsersQueryHandler`, `SearchUsersPayload`, `SearchUsersQueryPayload`).
   - Payload racine imbriqué : `{ query: { searchText, ... }, page, limit, sorting, orderBy }`.
   - Paramètre de recherche texte nommé `searchText` sur tous les listings.
   - Réponse JSON uniforme `{ items, total }` produite via `PaginatedResponse::from()`.

### 2.3. Filtrage cross-BC et isolation PHPArkitect

`phparkitect.php` interdit toute dépendance directe entre Bounded Contexts. Un `<Aggregate>QueryBuilder` ne référence jamais un autre Bounded Context. Lorsqu'un filtre nécessite des identifiants issus d'un autre Bounded Context :

- Le Bounded Context consommateur définit un port local dans sa propre couche (anti-corruption layer) ou consomme une projection locale.
- Le `ListProvider` pré-résout les identifiants via ce port avant de les transmettre au `QueryBuilder` comme tableau scalaire (`IN (:ids)`).
- Le tri sur un champ d'un autre Bounded Context est exclu par défaut en première version et documenté comme limitation.

---

## 3. Conséquences

### Positives

- Réutilisation directe des Value Objects, accesseurs et invariants déjà portés par les agrégats de domaine lors du mapping `fromEntity()`.
- Élimination des N+1 sur les données hors-agrégat grâce au pattern `DataLoaderInterface` batch.
- Sécurité contre les injections DQL et les erreurs de typage via `Sort<TField of \BackedEnum>` et un `match` exhaustif vérifié par PHPStan niveau `max`.
- Isolation complète d'état entre requêtes (compatibilité mode worker FrankenPHP) grâce à l'instanciation par appel du `QueryBuilder`.
- Contrat HTTP homogène pour les consommateurs API et la documentation OpenAPI.

### Négatives / Coûts

- Hydratation d'entités Doctrine ORM sur la page courante (coût mémoire et CPU supérieur à un `SELECT` DBAL scalaire).
- Vigilance requise sur les jointures `OneToMany` dans `FluentQueryBuilder` pour éviter les produits cartésiens lors de la pagination.

### Risques et mitigations

- **Risque N+1 lors du mapping DTO** : toute relation non jointe ou donnée hors-agrégat doit passer par une jointure explicite (`ensureJoin` + `addSelect` sur `ManyToOne`/`OneToOne`) ou par un `DataLoaderInterface`.
- **Risque de duplication de lignes sur filtre `OneToMany`** : privilégier une clause `EXISTS` ou une pré-résolution d'IDs plutôt qu'une jointure `to-many` dans la requête paginée (voir [Playbook des listings paginés](../guides/listings.md)).

### Déclencheurs de révision

La bascule d'un listing vers un Read Model DBAL à plat (`*Finder` / projection dédiée) doit être envisagée pour l'endpoint concerné si l'un des seuils suivants est atteint :

1. Multiplication non maîtrisée des requêtes SQL (N+1) lors de la sérialisation d'une page.
2. Consommation mémoire PHP excessive lors de l'hydratation d'une page complète.
3. Dépassement des objectifs de latence API imputable à l'hydratation ORM.

---

## 4. Alternatives envisagées

- **Tout en Read Models DBAL à plat (`*Finder`)** : performance maximale et empreinte mémoire minimale, mais duplication des requêtes dynamiques et perte de réutilisation des Value Objects métier. Conservé comme solution de repli par endpoint si un déclencheur de révision est atteint.
- **Filtrage, tri et pagination en mémoire PHP** : rejeté car incompatible avec la volumétrie et le coût transfert base de données.
- **Injection directe du `QueryHandler` dans le contrôleur** : rejeté pour préserver le passage systématique par `QueryBusInterface` acté dans [ADR-0003](0003-cqrs-and-domain-events-architecture.md).

---

## 5. Plan de mise en œuvre

1. Supprimer le reliquat inutilisé `PaginatedView` et unifier sur `PaginatedResponse`.
2. Standardiser le Bounded Context de référence `User` sur le préfixe pluriel `SearchUsers*`.
3. Documenter le guide opérationnel et les pièges connus dans [docs/guides/listings.md](../guides/listings.md).
4. Aligner [ADR-0003](0003-cqrs-and-domain-events-architecture.md), [docs/architecture.md](../architecture.md) et [docs/domain/user.md](../domain/user.md).

---

## Références dans le dépôt

- Socle partagé : `src/Shared/Domain/Pagination/`, `src/Shared/Application/Pagination/PaginatedResponse.php`, `src/Shared/Application/DataLoader/DataLoaderInterface.php`, `src/Shared/Infrastructure/Persistence/Doctrine/FluentQueryBuilder.php`
- Implémentation de référence (`User`) : `src/User/Domain/Listing/`, `src/User/Application/Query/SearchUsersQuery.php`, `src/User/Application/Query/SearchUsersQueryHandler.php`, `src/User/Infrastructure/Persistence/Doctrine/Listing/`, `src/User/UserInterface/Http/Controller/SearchUsersController.php`, `src/User/UserInterface/Http/Payload/SearchUsersPayload.php`
- Guide opérationnel et pièges connus : [docs/guides/listings.md](../guides/listings.md)
