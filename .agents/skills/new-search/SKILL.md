---
name: new-search
description: >-
  Conçoit et implémente un endpoint de recherche et listing paginé
  Search<Aggregates> sur un agrégat DDD existant, selon ADR-0006 et le playbook
  docs/guides/listings.md. À utiliser pour ajouter une nouvelle route de recherche ou
  de listing paginé avec filtres, tri et pagination.
---

# Nouvelle recherche paginée `Search<Aggregates>`

Ce skill guide la conception et l'implémentation d'un endpoint de recherche
paginée pour un agrégat DDD existant, en suivant
`docs/adr/0006-paginated-listings-and-search-architecture.md` et
`docs/guides/listings.md`.

Déroulé : **inspecter -> présenter des propositions par défaut -> un seul tour
de questions -> valider le plan -> implémenter -> vérifier**. Ne pas poser les
questions une par une en texte libre.

## Étapes obligatoires

### 1. Charger les références

Lire dans cet ordre :

- `docs/adr/0006-paginated-listings-and-search-architecture.md`
- `docs/guides/listings.md` (source de vérité pour les conventions, la checklist de
  tests et le catalogue des pièges connus)
- L'implémentation de référence `SearchUsers` dans `src/User/` :
  - `src/User/Domain/Listing/`
  - `src/User/Application/Query/SearchUsersQuery.php` et `SearchUsersQueryHandler.php`
  - `src/User/Application/DTO/UserListItemResponse.php`
  - `src/User/Infrastructure/Persistence/Doctrine/Listing/`
  - `src/User/UserInterface/Http/Controller/SearchUsersController.php`
  - `src/User/UserInterface/Http/Payload/SearchUsersPayload.php` et `SearchUsersQueryPayload.php`

### 2. Identifier l'agrégat ciblé

Si l'agrégat et le Bounded Context sont fournis, vérifier l'existence de
`src/<BC>/Domain/Entity/<Aggregate>.php`.

Sinon, inventorier les agrégats disponibles dans `src/*/Domain/Entity/` et
poser une seule question via `ask_question` pour choisir l'agrégat cible avant
d'inspecter le mapping.

### 3. Inspecter le mapping ORM et les besoins de données

Lire `src/<BC>/Domain/Entity/<Aggregate>.php` et recenser :

- les champs scalaires et leurs types Doctrine ;
- les Value Objects mappés via `#[AsDbalType]` (types DBAL personnalisés) ;
- les objets embarqués (`#[ORM\Embedded]`) ;
- les relations `ManyToOne` / `OneToOne` (joinables en DQL) ;
- les relations `OneToMany` / `ManyToMany` (ne pas joindre directement dans le
  `SELECT` paginé ; prévoir `EXISTS` ou pré-résolution d'IDs) ;
- un éventuel soft delete (filtre obligatoire en tête de `search()`) ;
- les données d'affichage hors-agrégat nécessitant un `DataLoaderInterface`
  batch ;
- les règles de sécurité (rôle `#[IsGranted]` et périmètre serveur via
  `AuthenticatedSubject`).

### 4. Présenter les propositions par défaut

Avant toute question, présenter de manière concise (tableaux, moins de 25
lignes) :

- **Champs disponibles** : nom, type, mode d'accès (scalaire, `AsDbalType`,
  `Embedded`, relation joinable, `to-many`, hors-agrégat / cross-BC).
- **Filtres proposés** :
  - `searchText` (toujours proposé, nom uniformisé) avec les champs ciblés et
    la sémantique (`contains`, `prefix` ou `exact`) ;
  - filtres enum (`status[]`), booléens (`IS NULL` / `IS NOT NULL`), plages de
    dates (`*From` / `*To` au format ATOM), identifiants (`*Ids[]`).
- **Tris proposés** : colonnes locales indexées pour `<Aggregate>SortField`
  (les champs cross-BC ou calculés par `DataLoader` sont écartés et notés en
  limitation).
- **Données hors-agrégat / cross-BC** : besoin ou non d'un `DataLoaderInterface`
  ou d'un port local (ACL) pour pré-résoudre des identifiants.
- **Route et sécurité** : `POST /api/<aggregates>/search` (nom de route
  `api_<aggregates>_search`), rôle `#[IsGranted]` et filtre de périmètre via
  `AuthenticatedSubject`.
- **Contrat de sortie** : `{ items, total }` via `PaginatedResponse::from()`.

### 5. Un seul tour de questions

Poser un seul `ask_question` (4 questions maximum, option recommandée en
premier) :

1. **Filtres** (multi-sélection) : filtres proposés au §4.
2. **Tris** (multi-sélection) : champs triables proposés au §4.
3. **Route et sécurité** : route et périmètre proposés, ou variante (route
   imbriquée sous un parent, autre rôle).
4. **Hors-agrégat / cross-BC** (uniquement si détecté) : `DataLoaderInterface`,
   port local ACL ou report en V2.

### 6. Proposer le plan avant toute écriture

Présenter le plan structuré et attendre validation avant d'écrire du code :

- Tableau de substitutions (`<BC>`, `<Aggregate>`, `<Aggregates>`,
  `<aggregates>`, `<alias>`, route).
- Filtres retenus et mapping ORM/DBAL.
- Liste blanche `<Aggregate>SortField`.
- `DataLoaderInterface` et stratégie cross-BC (le cas échéant).
- Liste exacte des fichiers à créer ou modifier par couche (`Domain/Listing/`,
  `Application/Query/`, `Application/DTO/`, `Application/Listing/`,
  `Infrastructure/Persistence/Doctrine/Listing/`, `UserInterface/Http/`,
  `tests/`).
- Checklist de tests unitaires et fonctionnels (cf. `docs/guides/listings.md` §6).
- Limitations explicites documentées.

### 7. Implémenter dans un worktree dédié

- Vérifier que le travail s'effectue sur une branche et un worktree dédié créés
  via `castor wt:create <branch>`.
- Suivre l'implémentation de référence `SearchUsers` et `docs/guides/listings.md`.
- Appliquer directement les solutions du catalogue des pièges connus
  (`docs/guides/listings.md` §7) si un cas correspondant se présente.

### 8. Vérifier

Exécuter dans le worktree :

```bash
castor qa:fast
castor test -- --filter=Search<Aggregates>
```

Avant un merge final, exécuter `castor qa`.

### 9. Mettre à jour la documentation

- Mettre à jour `docs/domain/<bc>.md` (nouvelle query, endpoint HTTP, champs de
  tri et cas limites).
- Si un nouveau piège Doctrine, Symfony ou PHPStan généralisable a été
  rencontré, l'ajouter au tableau de `docs/guides/listings.md` §7.

## Garde-fous non négociables

- **Nommage pluriel `Search<Aggregates>*`** : contrôleur, query, handler,
  payloads et tests portent tous le préfixe `Search<Aggregates>`. Ne pas
  utiliser `Get*`, `List*` ou `Find*` pour une recherche paginée.
- **Payload imbriqué immuable** : `final readonly class` avec
  `{ query: Search<Aggregates>QueryPayload, page, limit, sorting, orderBy }`.
  Les filtres vivent toujours sous `query`, jamais à la racine.
- **Champ texte uniformisé** : toujours nommé `searchText`.
- **Contrat de réponse uniforme** : `{ items, total }` via
  `PaginatedResponse::from()`.
- **Bus CQRS** : le contrôleur appelle `QueryBusInterface::ask(...)`, jamais le
  handler directement.
- **Isolation du `QueryBuilder`** : `#[Exclude]` obligatoire sur
  `<Aggregate>QueryBuilder`, instanciation à neuf par appel dans
  `Doctrine<Aggregate>ListProvider`, annotation `@extends FluentQueryBuilder<<Aggregate>>`.
- **Isolation des Bounded Contexts** : respecter la règle 10 de
  `phparkitect.php` (aucun import direct d'un autre Bounded Context).
- **Mode worker FrankenPHP** : réinitialiser le cache interne en début de
  `DataLoaderInterface::preload()`.
- **Erreurs API** : réponses d'erreur au format RFC 9457 (`ProblemDetailsSchema`).
