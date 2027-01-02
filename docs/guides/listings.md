# Playbook : listings paginés `Search<Aggregate>s`

Ce guide définit le modèle de référence pour concevoir, implémenter et tester un endpoint de recherche paginée dans Blueprint, en application de [ADR-0006](../adr/0006-paginated-listings-and-search-architecture.md).

L'implémentation de référence dans le dépôt est `SearchUsers` dans le Bounded Context `User` (`POST /api/users/search`).

---

## 1. Placeholders utilisés

| Placeholder | Exemple (`User`) | Description |
| --- | --- | --- |
| `<BC>` | `User` | Bounded Context propriétaire de l'agrégat |
| `<Aggregate>` | `User` | Nom PHP de l'agrégat racine (singulier) |
| `<Aggregates>` | `Users` | Nom PHP au pluriel utilisé dans `Search<Aggregates>*` |
| `<aggregates>` | `users` | Segment URL pluriel en kebab-case ou snake-case |
| `<alias>` | `u` | Alias DQL court (1 à 3 lettres) |

---

## 2. Vue d'ensemble du flux

```text
HTTP POST /api/<aggregates>/search
  └─ Search<Aggregates>Controller          (UserInterface/Http/Controller)
       ├─ #[CurrentUser] AuthenticatedUserInterface -> AuthenticatedSubject
       ├─ #[MapRequestPayload(acceptFormat: 'json')] Search<Aggregates>Payload
       └─ QueryBusInterface::ask(new Search<Aggregates>Query(...))
            └─ Search<Aggregates>QueryHandler   (Application/Query)
                 ├─ construit Criteria + Page + Sort::fromScalars()
                 ├─ appelle <Aggregate>ListProviderInterface (Domain/Listing)
                 │    └─ Doctrine<Aggregate>ListProvider (Infrastructure/.../Listing)
                 │         └─ <Aggregate>QueryBuilder::create($em) (extends FluentQueryBuilder)
                 │              └─ PaginatedResult<<Aggregate>>
                 ├─ précharge les données hors-agrégat via DataLoaderInterface::preload($ids)
                 └─ retourne PaginatedResponse::from($result, <Aggregate>ListItemResponse::fromEntity(...))
```

---

## 3. Frontières et conventions obligatoires

### Frontières d'architecture

- **`FluentQueryBuilder` et `*QueryBuilder`** : jamais injectés par le conteneur DI (attribut `#[Exclude]` obligatoire sur chaque `*QueryBuilder`), jamais référencés depuis `Domain`, `Application` ou `UserInterface`. Seul `Doctrine<Aggregate>ListProvider` instancie `<Aggregate>QueryBuilder`.
- **Isolation d'état (mode worker FrankenPHP)** : `Doctrine<Aggregate>ListProvider::search()` crée un nouvel objet `<Aggregate>QueryBuilder` à chaque appel. Un `DataLoaderInterface` réinitialise son cache interne en début de `preload()`.
- **Isolation entre Bounded Contexts** : `phparkitect.php` interdit tout import d'un autre Bounded Context. Un `*QueryBuilder` ne connaît que son agrégat. Si un filtre dépend d'un autre Bounded Context, le `ListProvider` pré-résout les identifiants via un port local (ACL) ou une projection locale, puis passe ces identifiants en paramètre scalaire (`IN (:ids)`).

### Convention de nommage `Search<Aggregates>*`

Tout endpoint de recherche ou de listing paginé porte le préfixe au pluriel `Search<Aggregates>` afin de le distinguer des lectures ciblées (`Get<Aggregate>`, `List<Aggregates>`).

| Élément | Emplacement | Exemple `User` |
| --- | --- | --- |
| Contrôleur | `UserInterface/Http/Controller/` | `SearchUsersController` |
| Payload racine | `UserInterface/Http/Payload/` | `SearchUsersPayload` |
| Payload filtres | `UserInterface/Http/Payload/` | `SearchUsersQueryPayload` |
| Query | `Application/Query/` | `SearchUsersQuery` |
| Query Handler | `Application/Query/` | `SearchUsersQueryHandler` |
| DTO de sortie item | `Application/DTO/` | `UserListItemResponse` |
| Port DataLoader (si besoin) | `Application/Listing/` | `UserMetadataDataLoaderInterface` |
| Port ListProvider | `Domain/Listing/` | `UserListProviderInterface` |
| Critères de recherche | `Domain/Listing/` | `UserSearchCriteria` |
| Enum champs de tri | `Domain/Listing/` | `UserSortField` |
| Adaptateur ListProvider | `Infrastructure/Persistence/Doctrine/Listing/` | `DoctrineUserListProvider` |
| QueryBuilder métier | `Infrastructure/Persistence/Doctrine/Listing/` | `UserQueryBuilder` |
| Adaptateur DataLoader (si besoin) | `Infrastructure/Persistence/Doctrine/Listing/` | `DbalUserMetadataDataLoader` |
| Route Symfony | `#[Route]` sur le contrôleur | `POST /api/users/search` (`api_users_search`) |

### Contrat HTTP uniforme

- **Payload imbriqué** : les filtres métier vivent sous la clé `query`, la pagination et le tri à la racine :

```json
{
  "query": {
    "searchText": "alice",
    "createdFrom": "2026-01-01T00:00:00+00:00"
  },
  "page": 1,
  "limit": 20,
  "sorting": "createdAt",
  "orderBy": "desc"
}
```

- **Recherche texte uniformisée** : le champ de recherche libre dans `Search<Aggregates>QueryPayload` se nomme toujours `searchText`, quelle que soit la sémantique SQL sous-jacente (contient, préfixe ou correspondance exacte). La sémantique est documentée dans les attributs OpenAPI et de validation.
- **Réponse paginée uniforme** : `{ "items": [...], "total": 42 }` via `PaginatedResponse::from()`.
- **Erreurs HTTP** : format RFC 9457 (`application/problem+json`), documenté via `ProblemDetailsSchema`.

---

## 4. Socle partagé à réutiliser

| Composant | Chemin | Rôle |
| --- | --- | --- |
| `Page` | `src/Shared/Domain/Pagination/Page.php` | Pagination domaine (`MIN_LIMIT = 1`, `MAX_LIMIT = 100`, `DEFAULT_LIMIT = 20`) |
| `PaginatedResult<T>` | `src/Shared/Domain/Pagination/PaginatedResult.php` | Résultat paginé retourné par `ListProviderInterface::search()` |
| `Sort<TField>` | `src/Shared/Domain/Pagination/Sort.php` | Tri typé par enum + `Sort::fromScalars()` |
| `SortDirection` | `src/Shared/Domain/Pagination/SortDirection.php` | Enum `asc` / `desc` |
| `PaginatedResponse<T>` | `src/Shared/Application/Pagination/PaginatedResponse.php` | Wrapper JSON `{ items, total }` avec `from()` |
| `DataLoaderInterface<TKey, TValue>` | `src/Shared/Application/DataLoader/DataLoaderInterface.php` | Préchargement batch des données hors-agrégat |
| `FluentQueryBuilder<TEntity>` | `src/Shared/Infrastructure/Persistence/Doctrine/FluentQueryBuilder.php` | Socle Doctrine (`ensureJoin`, `where`, `applySort` avec `NULLS LAST`, `paginate` avec tie-breaker `id ASC`, `likeContains`, `likePrefix`) |
| `AuthenticatedSubject` | `src/Shared/Domain/Security/AuthenticatedSubject.php` | Transport du périmètre sécurité vers la couche Application |
| `EnumValuesTrait` | `src/Shared/Utility/EnumValuesTrait.php` | Expose `values(): array` sur les enums utilisés avec `Assert\Choice` |
| Réponses RFC 9457 (`#/components/responses/*`) | `config/packages/nelmio_api_doc.yaml` | Réponses OpenAPI réutilisables (`BadRequest`, `Unauthorized`, `Forbidden`, `NotFound`, `Conflict`, `ValidationFailed`) référençant `ProblemDetailsSchema` |

---

## 5. Décisions à prendre avant d'écrire du code

Avant d'implémenter un nouveau listing, formaliser les réponses aux points suivants dans la spécification ou la description de PR :

1. **Besoin métier** : filtres attendus et sémantique (`contains`, `prefix`, `exact`, `IN`, plage de dates, `IS NULL` / `IS NOT NULL`), champs triables, tri par défaut, champs exposés dans `<Aggregate>ListItemResponse`.
2. **Mapping ORM** : inspecter `src/<BC>/Domain/Entity/<Aggregate>.php` pour distinguer :
   - colonnes scalaires et Value Objects via types DBAL personnalisés (`#[AsDbalType]`) ;
   - objets embarqués (`#[ORM\Embedded]`) ;
   - relations `ManyToOne` / `OneToOne` (joinables en DQL) ;
   - relations `OneToMany` / `ManyToMany` (ne pas joindre directement dans le `SELECT` paginé sans précaution, voir section 7) ;
   - soft delete éventuel (filtre obligatoire en tête de `search()`).
3. **Données hors-agrégat** : si un champ d'affichage vient d'une autre table ou d'un calcul SQL, prévoir un `DataLoaderInterface` batch plutôt qu'une requête par item.
4. **Périmètre de sécurité** : définir les rôles `#[IsGranted]` et les filtres de périmètre appliqués côté serveur à partir de `AuthenticatedSubject` (toujours appliqués en premier dans le `ListProvider`).
5. **Whitelist de tri** : lister explicitement les cas de `<Aggregate>SortField` en privilégiant les colonnes locales indexées.

---

## 6. Checklist minimale de tests

### Tests unitaires

- `<Aggregate>SearchCriteriaTest` : valeurs par défaut et immutabilité.
- `<Aggregate>QueryBuilderTest` : génération DQL, paramètres échappés (`%`, `_`, `\`), court-circuit des filtres `null`/vides, whitelist de tri.
- `Search<Aggregates>QueryHandlerTest` : conversion scalaires vers `Criteria`/`Page`/`Sort`, appel au `ListProvider`, appel à `DataLoader::preload()` et mapping `PaginatedResponse`.

### Tests fonctionnels (`Search<Aggregates>ControllerTest`)

1. **Cas nominal** : création de plusieurs entités, vérification de la structure d'un item et de `total`.
2. **Filtre `searchText`** : recherche insensible à la casse et caractères spéciaux SQL (`%`, `_`).
3. **Filtres métier** : au moins un test par filtre (statut/enum, booléen `IS NULL` / `IS NOT NULL`, plages de dates).
4. **Tri** : vérification `ASC` et `DESC` sur au moins un champ, et stabilité du tie-breaker.
5. **Pagination** : page 2 avec `limit = 1`, vérification de l'item retourné et de la constance de `total`.
6. **Sécurité (`401`)** : appel sans authentification rejeté en RFC 9457.
7. **Périmètre serveur** : un utilisateur restreint ne voit jamais les entités hors de son périmètre (même en ciblant un filtre explicite).
8. **Validation (`422`)** : `sorting` hors liste blanche, `orderBy` invalide, `limit` hors bornes `[1, 100]`, date mal formée.

---

## 7. Pièges connus (Doctrine, Symfony, PHPStan)

| Symptôme | Cause | Solution |
| --- | --- | --- |
| PHPStan : `should return PaginatedResult<<Aggregate>> but returns PaginatedResult<object>` | Annotation `@extends FluentQueryBuilder<<Aggregate>>` absente sur `<Aggregate>QueryBuilder`. | Ajouter `/** @extends FluentQueryBuilder<<Aggregate>> */` sur la classe concrète. |
| `Assert\Choice` laisse passer n'importe quelle valeur sur un enum | `callback: [Enum::class, 'cases']` retourne des instances d'enum, pas des chaînes. | Exposer une méthode statique `values(): array` retournant `list<string>` et passer `callback: [Enum::class, 'values']`. |
| `Assert\Choice` sur un `array` accepte des valeurs invalides | L'option `multiple: true` est omise. | Ajouter `multiple: true` sur `#[Assert\Choice(..., multiple: true)]`. |
| `#[MapQueryString]` retourne `500` au lieu de `422` sur erreur de validation | Sur un listing en `GET`, `MapQueryString` lève par défaut une `HttpException` 404/500 selon la config. | Passer `#[MapQueryString(validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY)]`. |
| Pagination faussée ou doublons lors d'un filtre sur une relation `OneToMany` | Un `JOIN` sur une collection produit un produit cartésien avant `LIMIT` / `OFFSET` dans `FluentQueryBuilder::paginate()`. | Utiliser une sous-requête `EXISTS (...)` dans `where()`, ou pré-résoudre les identifiants en DBAL avant de filtrer par `IN (:ids)`. Ne pas joindre une collection `to-many` dans le `SELECT` paginé. |
| `[Semantical Error] Class Parent has no field or association named <field>` en héritage `JOINED` | L'association pointe vers la classe parente abstraite, pas vers la sous-classe concrète. | Joindre explicitement la sous-classe concrète (`innerJoin(SubClass::class, 'sub', Join::WITH, 'sub.id = root.parent')`) sans `addSelect('sub')`. |
| `paginate()` retourne des tuples `[Entity, AutreEntity]` au lieu de `list<Entity>` | `addSelect()` appelé sur une jointure effectuée par classe concrète (hors association mappée). | Ne jamais appeler `addSelect()` sur une jointure par classe concrète. Pour l'eager loading d'affichage, joindre l'association mappée avec `addSelect()` ou utiliser un `DataLoaderInterface`. |
| `[Syntax Error] Expected known function, got 'CAST'` sur un filtre de colonne JSON | Le DQL Doctrine ne supporte pas nativement `CAST(... AS text)` ou les opérateurs JSONB PostgreSQL. | Pré-résoudre les identifiants en SQL DBAL natif depuis le `ListProvider`, puis passer `list<string>` au `QueryBuilder` (`IN (:ids)`, ou condition fausse `1 = 0` si la liste est vide). |
| Parcours d'une hiérarchie auto-référencée lent en PHP | Chargement itératif N+1 des parents/enfants via l'ORM. | Exécuter une requête DBAL `WITH RECURSIVE` PostgreSQL en un aller-retour pour récupérer la liste des identifiants du périmètre. |
| PHPStan refuse `array<string>` (colonne JSON) pour un champ `list<string>` du DTO | Une colonne JSON Doctrine est typée `array`, sans garantie de clés séquentielles. | Appliquer `array_values(...)` dans `<Aggregate>ListItemResponse::fromEntity()`. |
| Fuite d'état entre requêtes sous FrankenPHP | Un `DataLoader` conserve son cache interne ou un `QueryBuilder` est réutilisé. | Vider `$this->cache = []` en début de `preload()` et instancier un nouveau `QueryBuilder` à chaque appel à `search()`. |

---

## 8. Limitations à documenter dans la PR

Mentionner explicitement dans la description de PR tout écart assumé par rapport au besoin initial :

- Champs non triables (par exemple champs issus d'un autre Bounded Context ou calculés par `DataLoader`).
- Filtres non couverts en première version.
- Sémantique volontairement restreinte de `searchText` (par exemple correspondance exacte sur un identifiant métier).

---

## 9. Vérification avant livraison

Exécuter dans le worktree dédié :

```bash
castor qa:fast          # formatage, PHPStan max, PHPArkitect, linters, schéma Doctrine, PHPUnit
castor docs:check       # markdownlint et liens internes
```

Avant un merge final ou une release, lancer la suite complète avec `castor qa`.
