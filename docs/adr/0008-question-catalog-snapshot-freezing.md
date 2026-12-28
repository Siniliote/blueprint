# ADR-0008 : Figeage par snapshot du référentiel de questions

**Statut** : Accepté<br>
**Date** : 2026-12-28<br>
**Stack cible** : PHP 8.5, Symfony 8.2, Doctrine ORM/DBAL, PostgreSQL, PHPArkitect<br>
**Couches impactées** : `QuestionCatalog/Domain`, `QuestionCatalog/Application`, `QuestionCatalog/Infrastructure`, `QuestionCatalog/UserInterface`, `Migrations`<br>
**ADR liés** :

- [ADR-0001 : Gestion des erreurs API (RFC 9457)](0001-api-error-handling-rfc-9457.md)
- [ADR-0002 : Types Doctrine auto-configurés](0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0003 : Architecture CQRS et événements de domaine](0003-cqrs-and-domain-events-architecture.md)
- [ADR-0004 : Gestion explicite des erreurs (Result)](0004-functional-error-handling-result-and-validated-value-objects.md)
- [ADR-0006 : Conception des listings paginés et recherche multi-critères](0006-paginated-listings-and-search-architecture.md)
- [ADR-0007 : Architecture d'autorisation hybride (RBAC et périmètre ReBAC)](0007-hybrid-authorization-rbac-rebac.md)

---

## 1. Contexte et problème

La fonctionnalité F1 introduit un référentiel de thèmes et de questions d'entretien paramétrable par le Lead Dev selon le rôle visé (`ALL`, `BACK`, `FRONT`), afin de préparer les trames d'entretien des collaborateurs Back et Front.

Ce référentiel doit répondre à quatre contraintes structurantes :

1. **Intégrité historique des entretiens (F2)** : le Lead Dev doit pouvoir renommer un thème, reformuler une question, réordonner la trame, masquer un thème ou désactiver une question à tout moment, sans jamais altérer rétroactivement les entretiens déjà créés ou clôturés.
2. **Cohérence de prévisualisation** : le Lead Dev doit pouvoir prévisualiser la trame exacte qui sera générée pour un profil `BACK` ou `FRONT`, dans un ordre déterministe et sans inclure de questions inactives ou rattachées à un thème masqué.
3. **Traçabilité sans perte de référence** : supprimer physiquement un thème ou une question risquerait de casser l'auditabilité et les références historiques.
4. **Confidentialité du référentiel** : l'administration et la consultation du référentiel sont réservées exclusivement au Lead Dev. Les collaborateurs et le CTO ne doivent pas accéder aux endpoints de `QuestionCatalog`, même s'ils disposent d'un compte authentifié.

---

## 2. Décision

### 2.1. Bounded Context isolé `QuestionCatalog`

Le référentiel est isolé dans un Bounded Context dédié sous `src/QuestionCatalog/`, structuré selon l'architecture DDD / CQRS du dépôt (`Domain`, `Application`, `Infrastructure`, `UserInterface`). Il expose deux agrégats racines distincts : `QuestionTheme` (`question_themes`) et `Question` (`questions`).

### 2.2. Archivage et masquage sans suppression physique

Aucune opération de suppression physique (`DELETE`) n'est exposée dans le domaine, la couche Application ou l'API HTTP :

- Un thème alterne entre `ThemeStatus::VISIBLE` et `ThemeStatus::HIDDEN` (`hide()`, `show()`).
- Une question alterne entre `QuestionStatus::ACTIVE` et `QuestionStatus::INACTIVE` (`deactivate()`, `activate()`).
- En base PostgreSQL, la clé étrangère `questions.theme_id -> question_themes.id` porte `ON DELETE RESTRICT`.

### 2.3. Figeage par snapshot immuable par valeur

Pour découpler le cycle de vie du référentiel (F1) de l'historique des entretiens (F2), `QuestionCatalog` définit un contrat de snapshot immuable par valeur dans `src/QuestionCatalog/Domain/ValueObject/` :

- `RoleTemplateSnapshot` encapsule le profil cible (`TemplateProfile`), l'horodatage de capture (`capturedAt`) et la liste ordonnée des questions retenues.
- `TemplateQuestionSnapshot` copie par valeur les données nécessaires à un entretien (`questionId`, `themeId`, `themeName`, `themeDisplayOrder`, `label`, `roleTarget`, `required`, `displayOrder`).

La requête `PreviewQuestionTemplateQuery` produit cette trame via `DbalTemplatePreviewFinder`, qui filtre strictement :

- `questions.status = 'ACTIVE'` ;
- `question_themes.status = 'VISIBLE'` (masquer un thème exclut toutes ses questions de la trame sans altérer le statut propre de chaque question) ;
- `questions.role_target IN ('ALL', profile)` ;
- tri déterministe `t.display_order ASC, t.id ASC, q.display_order ASC, q.id ASC`.

Lorsque F2 créera un entretien, il consommera ce snapshot et persistera les valeurs copiées dans son propre modèle.

### 2.4. Contrôle d'accès Lead en mode refus par défaut

L'accès au contexte s'appuie sur le moteur hybride d'[ADR-0007](0007-hybrid-authorization-rbac-rebac.md) :

- **RBAC** : `QuestionCatalogPermissionNode` (`question_theme`, `question`, `question_template`) vérifié sur chaque route via `#[RequirePermission]`. Les routes d'écriture qui retournent la vue relue exigent à la fois la permission d'écriture (`create` ou `update`) et `:read` afin d'échouer en `403` avant l'ouverture de la transaction Doctrine.
- **Périmètre ReBAC Lead** : `ActorRoleScope` porte `ActorRole` (`LEAD`, `COLLABORATOR`, `CTO`), décodé strictement depuis l'en-tête `X-Auth-Role` par `ActorRoleScopeDecoder` :
  - en-tête absent -> `null` (refus `403` par `LeadAccessPermissionStrategy`) ;
  - en-tête présent mais mal formé (vide, espaces, casse incorrecte, valeur inconnue ou en-têtes multiples) -> `401` (`CustomUserMessageAuthenticationException`).
- **Triple contrôle** : `#[RequirePermission]` sur les contrôleurs, `AuthorizationGuard::assertGrantedOn()` avec `QuestionCatalogResourceContext` et `LeadAccessPermissionStrategy` dans tous les handlers, et `QuestionQueryBuilder::withLeadAccess()` (valeur par défaut `false` -> `WHERE 1 = 0`) dans le listing paginé.

---

## 3. Conséquences

### Positives

- Les entretiens créés en F2 resteront immunisés contre toute modification ultérieure des libellés, des thèmes, de l'ordre ou du statut des questions dans F1.
- Le masquage d'un thème retire immédiatement ses questions des nouvelles trames sans détruire leur état `ACTIVE` / `INACTIVE`, permettant un réaffichage sans perte de configuration.
- L'ordre d'une trame est reproductible entre deux appels grâce aux critères de tri incluant les identifiants en bris d'égalité.
- L'accès est strictement cloisonné au rôle `LEAD` sur l'ensemble des couches (authentification, contrôleur, handler, SQL).

### Négatives / Coûts

- F2 devra stocker les copies par valeur issues de `TemplateQuestionSnapshot` au lieu de s'appuyer sur une jointure directe vers `questions` pour afficher un entretien passé.
- Les tables `question_themes` et `questions` conservent les éléments masqués ou désactivés dans la durée, ce qui impose de filtrer explicitement sur les statuts lors de la construction d'une trame.

### Risques et mitigations

- **Oubli du filtre de visibilité du thème lors d'une évolution de requête** : centraliser la requête de trame dans `DbalTemplatePreviewFinder` et couvrir l'exclusion des thèmes `HIDDEN` par des tests d'intégration et fonctionnels dédiés.
- **Dérive entre l'autorisation en mémoire et le filtre SQL de recherche** : maintenir `QuestionSearchCriteria::$leadAccess = false` par défaut et tester la parité entre `LeadAccessPermissionStrategy` et `QuestionQueryBuilder::withLeadAccess()`.
- **Création de doublons de thèmes par variation de casse ou d'espaces** : stocker `normalized_name` et imposer une contrainte unique PostgreSQL `uniq_question_themes_normalized_name` en complément de la vérification applicative.

---

## 4. Alternatives envisagées

- **Référence directe par clé étrangère depuis F2 vers `questions` sans copie par valeur** : rejeté. Toute modification de libellé, de thème ou d'ordre dans F1 modifierait rétroactivement les entretiens passés, ou empêcherait le Lead Dev d'éditer une question déjà utilisée.
- **Versioning complet par révisions de catalogue (table `question_revisions` et numéros de version de trame)** : rejeté pour F1. Ajoute une complexité importante de modélisation et de requêtage alors que la capture par valeur dans `RoleTemplateSnapshot` répond au besoin d'immutabilité historique de F2.
- **Suppression physique ou soft-delete ORM (`deleted_at`)** : rejeté. La suppression physique casse la traçabilité des identifiants `questionId` / `themeId` conservés dans les snapshots. Un soft-delete ORM masque le cycle de vie métier explicite (`VISIBLE`/`HIDDEN` et `ACTIVE`/`INACTIVE`) attendu par le Lead Dev.
- **Contrôle d'accès limité à un rôle Symfony global sans `ActorRoleScope`** : rejeté. Ne réutilise pas le moteur hybride d'ADR-0007 et ne garantit pas la parité entre `LeadAccessPermissionStrategy` et le filtrage SQL des listings.

---

## 5. Plan de mise en œuvre

- **Étape 1 (Domain et Application)** : implémenter `QuestionTheme`, `Question`, les Value Objects (`ThemeId`, `QuestionId`, `ThemeName`, `QuestionLabel`, `DisplayOrder`, `RoleTarget`, `TemplateProfile`, `QuestionStatus`, `ThemeStatus`, `ActorRole`, `TemplateQuestionSnapshot`, `RoleTemplateSnapshot`), la sécurité (`QuestionCatalogPermissionNode`, `ActorRoleScope`, `LeadAccessPermissionStrategy`), les 8 commandes, les 5 requêtes et les 6 événements de domaine.
- **Étape 2 (Infrastructure et persistance)** : implémenter les 4 types DBAL personnalisés, les repositories Doctrine, les finders DBAL, `QuestionQueryBuilder` + `DoctrineQuestionListProvider` + `DbalQuestionThemeSummaryDataLoader`, `ActorRoleScopeDecoder`, `QuestionCatalogProblemType` + `QuestionCatalogDomainExceptionResolver` et la migration PostgreSQL réversible `Version20261228220101`.
- **Étape 3 (UserInterface HTTP)** : exposer les contrôleurs `QuestionThemeController`, `QuestionController`, `SearchQuestionsController` et `PreviewQuestionTemplateController` ainsi que les payloads de validation associés.
- **Étape 4 (Tests et documentation)** : couvrir les invariants domaine, les requêtes DBAL, la parité mémoire / SQL, la matrice HTTP (`200`/`201`/`400`/`401`/`403`/`404`/`409`/`422`) et documenter le contexte dans `docs/domain/question-catalog.md` et `CONTEXT.md`.

---

## Références dans le dépôt

- `docs/domain/question-catalog.md`
- `src/QuestionCatalog/Domain/Entity/QuestionTheme.php`
- `src/QuestionCatalog/Domain/Entity/Question.php`
- `src/QuestionCatalog/Domain/ValueObject/RoleTemplateSnapshot.php`
- `src/QuestionCatalog/Domain/ValueObject/TemplateQuestionSnapshot.php`
- `src/QuestionCatalog/Domain/Security/ActorRoleScope.php`
- `src/QuestionCatalog/Domain/Security/LeadAccessPermissionStrategy.php`
- `src/QuestionCatalog/Domain/Security/QuestionCatalogPermissionNode.php`
- `src/QuestionCatalog/Infrastructure/Security/ActorRoleScopeDecoder.php`
- `src/QuestionCatalog/Infrastructure/Persistence/Doctrine/Finder/DbalTemplatePreviewFinder.php`
- `src/QuestionCatalog/Infrastructure/Persistence/Doctrine/Listing/QuestionQueryBuilder.php`
- `src/Migrations/Version20261228220101.php`
