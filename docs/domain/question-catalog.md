# Domaine : QuestionCatalog

- **Bounded Context** : `src/QuestionCatalog/`
- **Statut** : Actif
- **ADR liés** :
  - [ADR-0001 : Gestion des erreurs API (RFC 9457)](../adr/0001-api-error-handling-rfc-9457.md)
  - [ADR-0002 : Types Doctrine auto-configurés](../adr/0002-doctrine-custom-types-for-value-objects-and-uuids.md)
  - [ADR-0003 : CQRS et Événements de Domaine](../adr/0003-cqrs-and-domain-events-architecture.md)
  - [ADR-0004 : Gestion explicite des erreurs (Result)](../adr/0004-functional-error-handling-result-and-validated-value-objects.md)
  - [ADR-0006 : Conception des listings paginés et recherche multi-critères](../adr/0006-paginated-listings-and-search-architecture.md)
  - [ADR-0007 : Architecture d'autorisation hybride (RBAC et périmètre ReBAC)](../adr/0007-hybrid-authorization-rbac-rebac.md)
  - [ADR-0008 : Figeage par snapshot du référentiel de questions](../adr/0008-question-catalog-snapshot-freezing.md)
  - [ADR-0009 : Création d'entretien et accès collaborateur protégé](../adr/0009-interview-creation-and-protected-collaborator-access.md)

## 1. Périmètre

Le Bounded Context `QuestionCatalog` gère le référentiel des thèmes et des questions d'entretien par rôle cible (création, renommage, masquage et réaffichage des thèmes ; création, modification, activation et désactivation des questions ; recherche paginée multi-critères ; prévisualisation de trame active par profil). Il produit des snapshots immuables par valeur (`RoleTemplateSnapshot`) destinés au figeage des entretiens lors de leur création.

Ce contexte ne gère ni le déroulement des entretiens, ni le stockage des réponses, ni la consultation par les collaborateurs ou le CTO.

## 2. Agrégats, Value Objects et invariants

| Élément | Type | Règles et invariants vérifiés |
| --- | --- | --- |
| `QuestionTheme` | Agrégat (`question_themes`) | Identifié par `ThemeId` ; nom porté par `ThemeName` avec clé d'unicité `normalized_name` ; statut `ThemeStatus` (`VISIBLE` par défaut) ; ordre `DisplayOrder` ; horodatages `createdAt` et `updatedAt` en `datetimetz_immutable`. |
| `Question` | Agrégat (`questions`) | Identifiée par `QuestionId` ; rattachée à un `QuestionTheme` existant (`ON DELETE RESTRICT`) ; libellé `QuestionLabel` ; cible `RoleTarget` ; indicateur `required` ; ordre `DisplayOrder` ; statut `QuestionStatus` (`ACTIVE` par défaut) ; horodatages `createdAt` et `updatedAt`. |
| `ThemeId` | Value Object (`question_theme_id`) | UUID v7 généré via `QuestionCatalogIdGenerator` (`SymfonyQuestionCatalogIdGenerator`). |
| `QuestionId` | Value Object (`question_id`) | UUID v7 généré via `QuestionCatalogIdGenerator` (`SymfonyQuestionCatalogIdGenerator`). |
| `ThemeName` | Value Object (`theme_name`) | Nettoyé par `mb_trim()`, non vide, 120 caractères maximum (`ThemeName::MAX_LENGTH`). `normalized()` replie les espaces consécutifs en un espace simple et convertit en minuscules. |
| `QuestionLabel` | Value Object (`question_label`) | Nettoyé par `mb_trim()`, non vide, 500 caractères maximum (`QuestionLabel::MAX_LENGTH`). |
| `DisplayOrder` | Value Object | Entier supérieur ou égal à `0`, validé via `Result` (`InvalidDisplayOrderException` si négatif). |
| `RoleTarget` | Enum | Rôle visé par une question : `ALL`, `BACK`, `FRONT`. `matchesProfile(TemplateProfile)` vérifie la correspondance avec un profil de trame. |
| `TemplateProfile` | Enum | Profil de trame d'entretien : `BACK`, `FRONT`. Résolution stricte sans nettoyage ni changement de casse (`InvalidTemplateProfileException`). `includedRoleTargets()` retourne `[ALL, BACK]` ou `[ALL, FRONT]`. |
| `QuestionStatus` | Enum | État du cycle de vie d'une question : `ACTIVE`, `INACTIVE`. |
| `ThemeStatus` | Enum | Visibilité d'un thème dans les trames : `VISIBLE`, `HIDDEN`. |
| `TemplateQuestionSnapshot` | Value Object | Copie immuable par valeur d'une question active et des attributs de son thème (`questionId`, `themeId`, `themeName`, `themeDisplayOrder`, `label`, `roleTarget`, `required`, `displayOrder`). |
| `RoleTemplateSnapshot` | Value Object | Snapshot immuable de trame pour un `TemplateProfile`, horodaté (`capturedAt`) et contenant la liste ordonnée des `TemplateQuestionSnapshot` (`totalQuestions()`). |
| `QuestionSortField` | Enum | Champs de tri autorisés pour la recherche : `displayOrder`, `createdAt`, `updatedAt`, `label`, `roleTarget`, `status`. |

Invariants métier :

- **Absence de suppression physique** : aucune commande ni route HTTP `DELETE` n'existe pour les thèmes et les questions. Le retrait opérationnel repose sur le masquage d'un thème (`ThemeStatus::HIDDEN`) et la désactivation d'une question (`QuestionStatus::INACTIVE`). En base, la contrainte `questions.theme_id -> question_themes.id` utilise `ON DELETE RESTRICT`.
- **Unicité normalisée du nom de thème** : deux thèmes ne peuvent pas partager le même `ThemeName::normalized()`. Cette unicité est vérifiée dans `CreateQuestionThemeHandler` et `RenameQuestionThemeHandler`, puis garantie en base par l'index unique `uniq_question_themes_normalized_name`.
- **Effet d'un thème `HIDDEN` sur la prévisualisation** : masquer un thème ne modifie pas le statut individuel de ses questions, mais exclut toutes ses questions de la prévisualisation de trame. `TemplatePreviewFinderInterface::findActiveQuestionsForProfile()` conserve uniquement les questions avec `questions.status = 'ACTIVE'`, `question_themes.status = 'VISIBLE'` et `questions.role_target IN ('ALL', profile)`.
- **Idempotence des mutations** : `QuestionTheme::rename()`, `hide()`, `show()` ainsi que `Question::update()`, `activate()`, `deactivate()` ne modifient pas `updatedAt` et n'émettent aucun événement si l'état cible est identique à l'état actuel.
- **Ordre déterministe** : la liste des thèmes suit `(display_order ASC, id ASC)`. La prévisualisation de trame suit `(t.display_order ASC, t.id ASC, q.display_order ASC, q.id ASC)`. La recherche paginée applique le tri par défaut `displayOrder ASC` avec bris d'égalité sur `id`.
- **Figeage par snapshot immuable** : `RoleTemplateSnapshot` et `TemplateQuestionSnapshot` copient les valeurs textuelles et structurelles au moment de la capture afin que toute modification ultérieure du référentiel reste sans effet sur un snapshot déjà figé.

## 3. Commandes, requêtes et événements de domaine

### Commandes (`command.bus`, transaction Doctrine)

- `CreateQuestionThemeCommand` (`CreateQuestionThemeHandler`) : vérifie `question_theme:create` + périmètre Lead, contrôle l'unicité du nom normalisé, crée `QuestionTheme` et le persiste via `QuestionThemeRepository`.
- `RenameQuestionThemeCommand` (`RenameQuestionThemeHandler`) : vérifie `question_theme:update` + périmètre Lead, charge le thème, contrôle l'unicité hors identifiant courant et appelle `QuestionTheme::rename()`.
- `HideQuestionThemeCommand` (`HideQuestionThemeHandler`) : vérifie `question_theme:update` + périmètre Lead et appelle `QuestionTheme::hide()`.
- `ShowQuestionThemeCommand` (`ShowQuestionThemeHandler`) : vérifie `question_theme:update` + périmètre Lead et appelle `QuestionTheme::show()`.
- `CreateQuestionCommand` (`CreateQuestionHandler`) : vérifie `question:create` + périmètre Lead, vérifie l'existence du thème cible, crée `Question` et la persiste via `QuestionRepository`.
- `UpdateQuestionCommand` (`UpdateQuestionHandler`) : vérifie `question:update` + périmètre Lead, charge la question et le thème cible, puis appelle `Question::update()`.
- `ActivateQuestionCommand` (`ActivateQuestionHandler`) : vérifie `question:update` + périmètre Lead et appelle `Question::activate()`.
- `DeactivateQuestionCommand` (`DeactivateQuestionHandler`) : vérifie `question:update` + périmètre Lead et appelle `Question::deactivate()`.

### Requêtes (`query.bus`, lecture DBAL et listing paginé)

- `ListQuestionThemesQuery` (`ListQuestionThemesHandler`) : vérifie `question_theme:read` + périmètre Lead et retourne `list<QuestionThemeView>` via `DbalQuestionThemeFinder` avec filtre optionnel sur `ThemeStatus`.
- `GetQuestionThemeQuery` (`GetQuestionThemeHandler`) : vérifie `question_theme:read` + périmètre Lead et retourne `QuestionThemeView`, ou lève `QuestionThemeNotFoundException`.
- `GetQuestionQuery` (`GetQuestionHandler`) : vérifie `question:read` + périmètre Lead et retourne `QuestionView` (incluant `themeName`), ou lève `QuestionNotFoundException`.
- `SearchQuestionsQuery` (`SearchQuestionsQueryHandler`) : vérifie `question:read` + périmètre Lead, transmet `leadAccess` dans `QuestionSearchCriteria` et retourne `PaginatedResponse<QuestionListItemResponse>` via `DoctrineQuestionListProvider` et `DbalQuestionThemeSummaryDataLoader`.
- `PreviewQuestionTemplateQuery` (`PreviewQuestionTemplateHandler`) : vérifie `question_template:read` + périmètre Lead, résout `TemplateProfile`, assemble `RoleTemplateSnapshot` via `DbalTemplatePreviewFinder` et retourne `RoleTemplatePreviewResponse`.

### Événements de domaine (`event.bus`, transport asynchrone post-flush)

- `QuestionThemeWasCreated` (`question_catalog.theme_created`) : émis à la création d'un thème (`aggregateId`, `name`, `displayOrder`, `occurredOn`).
- `QuestionThemeWasRenamed` (`question_catalog.theme_renamed`) : émis lorsque le nom ou l'ordre d'un thème change (`aggregateId`, `name`, `displayOrder`, `occurredOn`).
- `QuestionThemeVisibilityWasChanged` (`question_catalog.theme_visibility_changed`) : émis lors d'une transition `VISIBLE` / `HIDDEN` (`aggregateId`, `previousStatus`, `newStatus`, `occurredOn`).
- `QuestionWasCreated` (`question_catalog.question_created`) : émis à la création d'une question (`aggregateId`, `themeId`, `label`, `roleTarget`, `required`, `displayOrder`, `occurredOn`).
- `QuestionWasUpdated` (`question_catalog.question_updated`) : émis lorsqu'au moins un attribut éditable d'une question change (`aggregateId`, `themeId`, `label`, `roleTarget`, `required`, `displayOrder`, `occurredOn`).
- `QuestionStatusWasChanged` (`question_catalog.question_status_changed`) : émis lors d'une transition `ACTIVE` / `INACTIVE` (`aggregateId`, `previousStatus`, `newStatus`, `occurredOn`).

## 4. Endpoints HTTP et contrats

Toutes les routes exigent une authentification valide et le périmètre Lead (`X-Auth-Role: LEAD`). Les actions d'écriture qui relisent la ressource après commande exigent à la fois la permission d'écriture (`create` ou `update`) et `:read` via `#[RequirePermission]`, afin de renvoyer `403` avant toute transaction Doctrine si le droit de lecture manque. Aucune route `DELETE` n'est exposée.

| Méthode et route | Permissions `#[RequirePermission]` | Entrée / Sortie | Codes HTTP |
| --- | --- | --- | --- |
| `GET /api/question-themes` | `question_theme:read` | Paramètre query optionnel `status` (`VISIBLE` ou `HIDDEN`) ; Sortie : `QuestionThemeView[]` | `200`, `401`, `403`, `422` |
| `GET /api/question-themes/{id}` | `question_theme:read` | Paramètre `id` (UUID) ; Sortie : `QuestionThemeView` | `200`, `400`, `401`, `403`, `404` |
| `POST /api/question-themes` | `question_theme:create`, `question_theme:read` | Entrée : `CreateQuestionThemePayload` ; Sortie : `QuestionThemeView` + en-tête `Location` | `201`, `400`, `401`, `403`, `409`, `422` |
| `PUT /api/question-themes/{id}` | `question_theme:update`, `question_theme:read` | Paramètre `id` (UUID), Entrée : `UpdateQuestionThemePayload` ; Sortie : `QuestionThemeView` | `200`, `400`, `401`, `403`, `404`, `409`, `422` |
| `POST /api/question-themes/{id}/hide` | `question_theme:update`, `question_theme:read` | Paramètre `id` (UUID) ; Sortie : `QuestionThemeView` | `200`, `400`, `401`, `403`, `404` |
| `POST /api/question-themes/{id}/show` | `question_theme:update`, `question_theme:read` | Paramètre `id` (UUID) ; Sortie : `QuestionThemeView` | `200`, `400`, `401`, `403`, `404` |
| `GET /api/questions/{id}` | `question:read` | Paramètre `id` (UUID) ; Sortie : `QuestionView` | `200`, `400`, `401`, `403`, `404` |
| `POST /api/questions` | `question:create`, `question:read` | Entrée : `CreateQuestionPayload` ; Sortie : `QuestionView` + en-tête `Location` | `201`, `400`, `401`, `403`, `404`, `422` |
| `PUT /api/questions/{id}` | `question:update`, `question:read` | Paramètre `id` (UUID), Entrée : `UpdateQuestionPayload` ; Sortie : `QuestionView` | `200`, `400`, `401`, `403`, `404`, `422` |
| `POST /api/questions/{id}/activate` | `question:update`, `question:read` | Paramètre `id` (UUID) ; Sortie : `QuestionView` | `200`, `400`, `401`, `403`, `404` |
| `POST /api/questions/{id}/deactivate` | `question:update`, `question:read` | Paramètre `id` (UUID) ; Sortie : `QuestionView` | `200`, `400`, `401`, `403`, `404` |
| `POST /api/questions/search` | `question:read` | Entrée : `SearchQuestionsPayload` (`{ query, page, limit, sorting, orderBy }`) ; Sortie : `{ items: QuestionListItemResponse[], total: int }` | `200`, `400`, `401`, `403`, `422` |
| `GET /api/question-templates/{profile}/preview` | `question_template:read` | Paramètre `profile` (`BACK` ou `FRONT`) ; Sortie : `RoleTemplatePreviewResponse` | `200`, `400`, `401`, `403` |

Les schémas détaillés de requête et de réponse sont exposés par `GET /api/doc.json` (`castor sf nelmio:apidoc:dump --format=json`) et les contrats inter-services sont vérifiés dans `tests/Contract/`.

## 5. Codes d'erreur RFC 9457

Les exceptions métier du contexte sont traduites en réponses RFC 9457 par `QuestionCatalogDomainExceptionResolver` (`#[AsTaggedItem(priority: 85)]`) et publiées via `QuestionCatalogProblemTypeProvider` (`QuestionCatalogProblemType`).

| Code | Slug (`/problems/{slug}`) | Statut HTTP | Condition |
| --- | --- | --- | --- |
| `invalid_theme_id` | `invalid-theme-id` | `400` | Identifiant de thème au format UUID invalide. |
| `invalid_question_id` | `invalid-question-id` | `400` | Identifiant de question au format UUID invalide. |
| `invalid_template_profile` | `invalid-template-profile` | `400` | Profil de trame absent ou différent de `BACK` et `FRONT` (sans normalisation de casse ni suppression d'espaces). |
| `question_theme_not_found` | `question-theme-not-found` | `404` | Aucun thème ne correspond à l'identifiant fourni. |
| `question_not_found` | `question-not-found` | `404` | Aucune question ne correspond à l'identifiant fourni. |
| `question_theme_name_already_exists` | `question-theme-name-already-exists` | `409` | Un thème existe déjà avec le même nom normalisé. |
| `invalid_theme_name` | `invalid-theme-name` | `422` | Nom de thème vide ou supérieur à 120 caractères après `mb_trim()`. |
| `invalid_question_label` | `invalid-question-label` | `422` | Libellé de question vide ou supérieur à 500 caractères après `mb_trim()`. |
| `invalid_display_order` | `invalid-display-order` | `422` | Ordre d'affichage strictement négatif. |

Les erreurs transverses (`validation_failed` `422`, `unauthorized` `401`, `forbidden` `403`, erreurs serveur `500`) sont documentées dans le catalogue dynamique `GET /problems`.

## 6. Autorisation hybride (RBAC et périmètre Lead)

Le contexte `QuestionCatalog` applique le moteur d'autorisation hybride défini dans [ADR-0007](../adr/0007-hybrid-authorization-rbac-rebac.md) en mode refus par défaut (*fail-closed*) :

- **Catalogue de droits (`src/QuestionCatalog/Domain/Security/`)** : `QuestionCatalogPermissionNode` (`question_theme`, `question`, `question_template`) et `QuestionCatalogPermissionNodeProvider` (enregistré via le tag `app.permission_node_provider`).
- **Périmètre ReBAC Lead (`src/Shared/Domain/Security/` et `src/QuestionCatalog/Domain/Security/`)** :
  - `ActorRoleScope` (`src/Shared/Domain/Security/`, `SecurityScopeInterface`) porte le rôle métier `ActorRole` (`LEAD`, `COLLABORATOR`, `CTO`) sur `AuthenticatedSubject::$scopes`.
  - `QuestionCatalogResourceContext` (`ResourceContextInterface`) marque les ressources du référentiel lors de l'évaluation unitaire.
  - `LeadAccessPermissionStrategy` (`PermissionStrategyInterface`, tag `app.permission_strategy`) traite uniquement `QuestionCatalogResourceContext` et accorde l'accès en axe `scope` uniquement si `ActorRoleScope` est présent et vaut `ActorRole::LEAD`.
- **Décodage HTTP (`src/Shared/Infrastructure/Security/`)** : `ActorRoleScopeDecoder` (`SecurityScopeDecoderInterface`) lit l'en-tête `X-Auth-Role` :
  - En-tête absent : retourne `null` (le sujet est authentifié sans `ActorRoleScope`, puis refusé en `403` par `LeadAccessPermissionStrategy`).
  - En-tête présent mais vide, avec espaces, casse non exacte, valeur hors `LEAD|COLLABORATOR|CTO` ou en-têtes multiples : lève `CustomUserMessageAuthenticationException`, produisant une réponse RFC 9457 `401` (*fail-closed*).
- **Défense en profondeur sur trois niveaux** :
  1. **Contrôleur** : `#[RequirePermission]` vérifie l'axe RBAC avant la couche Application (incluant `:read` sur les écritures qui relisent la vue).
  2. **Handler CQRS** : `AuthorizationGuard::assertGrantedOn()` vérifie conjointement l'axe RBAC et le périmètre Lead via `LeadAccessPermissionStrategy`.
  3. **Filtre SQL de recherche** : `SearchQuestionsQueryHandler` extrait `ActorRoleScope` et passe `leadAccess` (par défaut `false` dans `QuestionSearchCriteria`) à `QuestionQueryBuilder::withLeadAccess()`, qui applique `WHERE 1 = 0` si l'acteur n'est pas `LEAD`.

## 7. Contrat de figeage F1 / F2

Le référentiel `QuestionCatalog` (F1) expose un contrat de capture immuable consommé par le Bounded Context [Interview](interview.md) (F2) sans couplage de clé étrangère sur le libellé courant ni dépendance directe entre contextes :

- `DbalActiveQuestionTemplateProvider` (`src/QuestionCatalog/Infrastructure/QuestionTemplate/`) implémente le Published Language `App\Shared\Application\QuestionTemplate\ActiveQuestionTemplateProviderInterface` défini dans `Shared`. Il convertit le profil demandé en `TemplateProfile`, interroge `TemplatePreviewFinderInterface`, assemble `RoleTemplateSnapshot` avec un horodatage UTC puis projette chaque `TemplateQuestionSnapshot` vers `FrozenTemplateQuestion` dans un `FrozenRoleTemplate`.
- `RoleTemplateSnapshot` représente la trame figée à un instant donné pour un `TemplateProfile` (`BACK` ou `FRONT`), avec son horodatage `capturedAt`, sa liste ordonnée `questions` et son compteur `totalQuestions()`.
- Chaque entrée `TemplateQuestionSnapshot` copie par valeur :
  - les identifiants de traçabilité `questionId` (`QuestionId`) et `themeId` (`ThemeId`) ;
  - les attributs du thème au moment de la capture (`themeName`, `themeDisplayOrder`) ;
  - les attributs de la question au moment de la capture (`label`, `roleTarget`, `required`, `displayOrder`).

Lorsqu'un entretien est ouvert dans `Interview`, `OpenInterviewHandler` capture cette trame via `ActiveQuestionTemplateProviderInterface` et persiste les valeurs copiées dans `interview_question_entries`. Renommer un thème, modifier le libellé d'une question, changer son ordre, la désactiver ou masquer son thème dans `QuestionCatalog` affecte uniquement les entretiens créés ultérieurement.

## 8. Cas limites, persistance et rollback

- **Persistance** : migration `src/Migrations/Version20261228220101.php` créant :
  - la table `question_themes` avec index `idx_question_themes_order (display_order, id)` et contrainte unique `uniq_question_themes_normalized_name (normalized_name)` ;
  - la table `questions` avec clé étrangère `theme_id -> question_themes(id) ON DELETE RESTRICT` et index `idx_questions_theme_id (theme_id)`, `idx_questions_role_status (role_target, status)` et `idx_questions_order (display_order, id)` ;
  - les types DBAL personnalisés `question_theme_id` (`ThemeIdType`), `question_id` (`QuestionIdType`), `theme_name` (`ThemeNameType`) et `question_label` (`QuestionLabelType`).
- **Cas limites vérifiés** :
  - `GET /api/question-templates/{profile}/preview` accepte tout segment de chemin non vide (`ALL`, valeur inconnue, `%20`) et laisse `TemplateProfile::fromString()` rejeter toute valeur autre que `BACK` ou `FRONT` en `400` (`invalid_template_profile`).
  - `GET /api/question-themes?status=` avec valeur vide ou inconnue est rejeté en `422` (`validation_failed`) par `ListQuestionThemesQueryPayload`.
  - `POST /api/questions/search` rejette `query.themeId` vide ou composé d'espaces en `422` (`validation_failed`), recherche `query.searchText` sans sensibilité à la casse sur `questions.label` et `question_themes.name` avec échappement `LIKE`, et charge les résumés de thèmes en batch via `DbalQuestionThemeSummaryDataLoader` (cache réinitialisé à chaque `preload()`).
- **Rollback et migrations** : la migration `Version20261228220101` implémente `down()` (suppression de la clé étrangère, puis suppression de `questions` et `question_themes`). En production, toute évolution future de schéma doit préserver la contrainte `ON DELETE RESTRICT` et éviter toute suppression destructive de colonnes utilisées par les snapshots ou les migrations en cours.
