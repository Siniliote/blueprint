# Domaine : Interview

- **Bounded Context** : `src/Interview/`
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

Le Bounded Context `Interview` gère le référentiel des collaborateurs de l'équipe (`Collaborator`), l'ouverture d'entretiens individuels avec figeage par valeur de la trame active de questions (`Interview` et `InterviewQuestionEntry`), le cycle de vie de l'accès protégé individuel (lien, mot de passe, QR code SVG et journal d'audit dans `InterviewAccess` et `InterviewAccessEvent`), le déverrouillage anti-bruteforce produisant une session bornée (`InterviewAccessSession`) ainsi que la consultation et la saisie des réponses de préparation côté collaborateur.

Ce contexte ne gère pas l'administration du référentiel de questions (portée par `QuestionCatalog`). La conduite de l'entretien en séance, l'édition des notes Lead et la clôture d'entretien restent hors périmètre de cette étape.

## 2. Agrégats, Value Objects et invariants

| Élément | Type | Règles et invariants vérifiés |
| --- | --- | --- |
| `Collaborator` | Agrégat (`collaborators`) | Identifié par `CollaboratorId` ; nom affiché `CollaboratorName` avec unicité sur `normalized_name` ; profil `CollaboratorProfile` (`BACK` ou `FRONT`) ; indicateur `active` (`true` par défaut) ; horodatages UTC `created_at` et `updated_at`. |
| `Interview` | Agrégat (`interviews`) | Identifié par `InterviewId` ; lié à un `Collaborator` (`ON DELETE RESTRICT`) ; copie du profil (`collaborator_profile`) ; période `InterviewPeriod` avec unicité par couple `(collaborator_id, normalized_period)` ; statut `InterviewStatus` (`PREPARATION` à l'ouverture) ; horodatages `template_captured_at`, `last_collaborator_accessed_at`, `created_at`, `updated_at`. |
| `InterviewQuestionEntry` | Entité enfant (`interview_question_entries`) | Identifiée par `InterviewQuestionEntryId` ; liée à `Interview` (`ON DELETE CASCADE`) ; copie figée par valeur d'une question (`source_question_id`, `source_theme_id`, `theme_name`, `theme_display_order`, `question_label`, `role_target`, `required`, `display_order`) ; réponse `collaborator_answer` ; champs Lead `lead_feedback_draft`, `lead_feedback_shared`, `lead_feedback_visibility` (`NONE` par défaut) et `private_note`. |
| `InterviewAccess` | Agrégat (`interview_accesses`) | Identifié par `InterviewAccessId` ; relation `OneToOne` vers `Interview` (`ON DELETE CASCADE`) ; `token_hash` unique (`AccessTokenHash`, 64 caractères hexadécimaux) ; `password_hash` ; `credential_version` (initialisé à `1`, incrémenté à chaque rotation ou révocation) ; statut persisté `InterviewAccessStatus` (`ACTIVE` ou `REVOKED`) ; horodatages `expires_at`, `revoked_at`, `last_accessed_at`. |
| `InterviewAccessSession` | Entité (`interview_access_sessions`) | Identifiée par `InterviewAccessSessionId` ; rattachée à `InterviewAccess` (`ON DELETE CASCADE`) ; porte `interview_id`, `collaborator_id`, `token_hash` unique, `credential_version`, `expires_at` (TTL glissant 30 min), `absolute_expires_at` (TTL absolu 2 h), `last_seen_at`, `revoked_at` et `revocation_reason`. |
| `InterviewAccessEvent` | Entité d'audit (`interview_access_events`) | Identifiée par `InterviewAccessEventId` ; enregistre `interview_id` (nullable si jeton inconnu), `event_type` (`InterviewAccessEventType`), `occurred_at`, `actor_identifier`, `actor_role` et `metadata` (`JSONB`). |
| `CollaboratorId`, `InterviewId`, `InterviewQuestionEntryId`, `InterviewAccessId`, `InterviewAccessSessionId`, `InterviewAccessEventId` | Value Objects UUID | UUID v7 générés via `InterviewIdGenerator` (`SymfonyInterviewIdGenerator`) et mappés par des types DBAL dédiés. |
| `CollaboratorName` | Value Object (`collaborator_name`) | Nettoyé par `mb_trim()`, non vide, 120 caractères maximum (`MAX_LENGTH`), normalisation en minuscules avec repli des espaces (`normalized()`, colonne `VARCHAR(255)`). |
| `CollaboratorProfile` | Enum | Profil technique du collaborateur : `BACK`, `FRONT`. Résolution stricte sans nettoyage ni changement de casse (`InvalidCollaboratorProfileException`). |
| `InterviewPeriod` | Value Object (`interview_period`) | Nettoyée par `mb_trim()`, non vide, 64 caractères maximum (`MAX_LENGTH`), normalisation en minuscules avec repli des espaces (`normalized()`, colonne `VARCHAR(128)`). |
| `InterviewStatus` | Enum | État de l'entretien : `PREPARATION`, `IN_PROGRESS`, `CLOSED`. |
| `FrozenQuestionData` | Value Object | Données figées d'une question transmises lors de `Interview::open()` pour instancier chaque `InterviewQuestionEntry`. |
| `LeadFeedbackVisibility` | Enum | Visibilité interne d'un retour Lead : `NONE`, `DRAFT`, `SHARED`. |
| `CollaboratorFeedbackStatus` | Enum | Statut de retour exposé au collaborateur : `NONE`, `IN_PROGRESS` (mappé depuis `DRAFT` sans livrer le contenu), `SHARED`. |
| `AccessPassword` | Value Object | Mot de passe en clair validé via `Result` : longueur comprise entre 8 (`MIN_LENGTH`) et 128 (`MAX_LENGTH`) caractères. |
| `AccessTokenHash` | Value Object (`access_token_hash`) | Condensat hexadécimal minuscule de 64 caractères (`LENGTH = 64`), calculé par HMAC-SHA256. |
| `GeneratedQrCode` | Value Object | Représentation SVG brute (`svg`) et URI encodée base64 (`dataUri`, préfixe `data:image/svg+xml;base64,`). |
| `InterviewAccessStatus` | Enum | Statut d'accès : `INACTIVE`, `ACTIVE`, `REVOKED`, `EXPIRED`. |
| `InterviewAccessEventType` | Enum | Types d'audit : `ACCESS_GENERATED`, `ACCESS_REGENERATED`, `PASSWORD_RESET`, `ACCESS_REVOKED`, `ACCESS_AUTH_SUCCEEDED`, `ACCESS_AUTH_FAILED`, `ACCESS_AUTH_BLOCKED`. |
| `InterviewSortField` | Enum | Champs de tri autorisés sur la recherche : `createdAt`, `updatedAt`, `period`, `status`, `lastAccessedAt`. |

Invariants métier :

- **Unicité `(collaborator_id, normalized_period)`** : un collaborateur ne peut pas avoir deux entretiens sur la même période normalisée. Cette règle est contrôlée dans `OpenInterviewHandler` puis garantie en base par `uniq_interviews_collaborator_period`.
- **Figeage F1 vers F2 par valeur** : `OpenInterviewHandler` capture la trame active via le contrat partagé `ActiveQuestionTemplateProviderInterface` (`DbalActiveQuestionTemplateProvider`) et recopie chaque question par valeur dans `interview_question_entries`, sans clé étrangère vers `questions` ou `question_themes`. Toute modification ultérieure du référentiel `QuestionCatalog` reste sans effet sur les entretiens déjà ouverts.
- **Double verrou lien et mot de passe** : un collaborateur doit connaître à la fois le jeton d'accès du lien individuel (256 bits d'entropie en Base64URL) et le mot de passe associé (`AccessPassword`, 8 à 128 caractères ou généré aléatoirement sur 16 caractères). Aucun secret en clair n'est stocké en base : le jeton est stocké sous forme de `token_hash` HMAC-SHA256 (`HmacAccessTokenHasher`) et le mot de passe est haché par le hasher Symfony `interview_access: 'auto'` (`SymfonyAccessPasswordHasher`). Le lien, le QR code SVG et le mot de passe temporaire ne sont renvoyés qu'au moment de leur génération ou réinitialisation.
- **Statut effectif d'accès** : `InterviewAccess::effectiveStatus($now)` calcule l'état courant à partir de l'horloge UTC : `REVOKED` si l'accès est révoqué, `EXPIRED` si `expires_at <= now`, `ACTIVE` sinon. L'absence d'accès correspond à `INACTIVE` dans les vues et filtres de recherche.
- **Expiration obligatoire dans le futur** : `InterviewAccess::generate()` et `InterviewAccess::regenerate()` rejettent toute date `expiresAt` antérieure ou égale à l'instant courant (`InvalidAccessExpirationException`, HTTP `422`).
- **Invalidation immédiate des sessions** : toute révocation (`revoke`), régénération (`regenerate`) ou réinitialisation de mot de passe (`resetPassword`) incrémente `credential_version` et appelle `InterviewAccessSessionRepository::revokeAllActiveByAccessId()` dans la même transaction.
- **Sessions bornées par double TTL** : chaque `InterviewAccessSession` est valide tant que `revoked_at` est nul, que `credential_version` correspond à l'accès courant et que l'instant courant est strictement inférieur à `expires_at` (TTL glissant de 30 minutes, `SLIDING_TTL_SECONDS = 1800`) et à `absolute_expires_at` (TTL absolu de 2 heures, `ABSOLUTE_TTL_SECONDS = 7200`). Chaque requête authentifiée appelle `touch()`, plafonné par `absolute_expires_at`.
- **Isolation un lien pour un collaborateur** : une session `Bearer` porte `CollaboratorAccessScope(collaboratorId, interviewId, sessionId)` et ne peut lire ou modifier que l'entretien lié à son jeton.
- **Étanchéité absolue des notes privées et brouillons** : `DbalCollaboratorInterviewFinder` n'inclut jamais les colonnes `lead_feedback_draft` ni `private_note` dans ses requêtes SQL. Lorsque `lead_feedback_visibility` vaut `DRAFT`, le collaborateur reçoit `feedbackStatus = IN_PROGRESS` et `sharedFeedback = null`. Seul l'état `SHARED` expose `lead_feedback_shared`.
- **Éditabilité limitée à la préparation** : `UpdateCollaboratorPreparationAnswerHandler` autorise la saisie de `collaborator_answer` uniquement lorsque `Interview::status()` vaut `PREPARATION`. Un entretien en statut `IN_PROGRESS` ou `CLOSED` renvoie `409` (`interview_not_editable`).

## 3. Commandes, requêtes et événements de domaine

### Commandes (`command.bus`, transaction Doctrine)

- `CreateCollaboratorCommand` (`CreateCollaboratorHandler`) : vérifie `collaborator:create` + périmètre Lead, contrôle l'unicité de `CollaboratorName::normalized()` et persiste `Collaborator`.
- `OpenInterviewCommand` (`OpenInterviewHandler`) : vérifie `interview:create` + périmètre Lead, vérifie l'existence du collaborateur et l'unicité `(collaborator_id, normalized_period)`, capture la trame active via `ActiveQuestionTemplateProviderInterface` et crée `Interview` avec ses `InterviewQuestionEntry` figées.
- `GenerateInterviewAccessCommand` (`GenerateInterviewAccessHandler`) : vérifie `interview_access:create` + périmètre Lead, refuse si un accès existe déjà (`409`), crée `InterviewAccess` et enregistre l'événement d'audit `ACCESS_GENERATED`.
- `ResetInterviewAccessPasswordCommand` (`ResetInterviewAccessPasswordHandler`) : vérifie `interview_access:update` + périmètre Lead, valide le nouveau mot de passe, appelle `InterviewAccess::resetPassword()`, révoque les sessions actives (`password_reset`) et enregistre `PASSWORD_RESET`.
- `RevokeInterviewAccessCommand` (`RevokeInterviewAccessHandler`) : vérifie `interview_access:update` + périmètre Lead, appelle `InterviewAccess::revoke()`, révoque les sessions actives (`access_revoked`) et enregistre `ACCESS_REVOKED`.
- `RegenerateInterviewAccessCommand` (`RegenerateInterviewAccessHandler`) : vérifie `interview_access:update` + périmètre Lead, remplace `token_hash` (et `password_hash` si un mot de passe est fourni), réactive l'accès, révoque les sessions actives (`access_regenerated`) et enregistre `ACCESS_REGENERATED`.
- `UnlockInterviewAccessCommand` (`UnlockInterviewAccessHandler`) : endpoint public de déverrouillage. Vérifie les seuils `BruteforceProtectorInterface`, exécute `ConstantTimePasswordVerifierInterface` en temps constant, enregistre l'audit hors transaction (`ACCESS_AUTH_FAILED`, `ACCESS_AUTH_BLOCKED` ou `ACCESS_AUTH_SUCCEEDED`), réinitialise le compteur `(tokenHash, clientIp)` en cas de succès, émet `InterviewAccessSession` et met à jour `last_accessed_at` et `last_collaborator_accessed_at`.
- `UpdateCollaboratorPreparationAnswerCommand` (`UpdateCollaboratorPreparationAnswerHandler`) : vérifie `collaborator_interview:update` + `CollaboratorAccessScope`, contrôle que l'entretien est en statut `PREPARATION`, charge l'entrée par `(entryId, interviewId)` et met à jour `collaborator_answer`.
- `LogoutCollaboratorSessionCommand` (`LogoutCollaboratorSessionHandler`) : vérifie `collaborator_interview:read` + `CollaboratorAccessScope` et révoque la session courante (`revocation_reason = logout`).

### Requêtes (`query.bus`, lecture DBAL et listing paginé)

- `ListCollaboratorsQuery` (`ListCollaboratorsHandler`) : vérifie `collaborator:read` + périmètre Lead et retourne `list<CollaboratorView>` triée par `(display_name ASC, id ASC)` via `DbalCollaboratorFinder`, avec filtre optionnel `active`.
- `GetCollaboratorQuery` (`GetCollaboratorHandler`) : vérifie `collaborator:read` + périmètre Lead et retourne `CollaboratorView` ou lève `CollaboratorNotFoundException`.
- `GetInterviewQuery` (`GetInterviewHandler`) : vérifie `interview:read` + périmètre Lead et retourne `InterviewLeadView` (incluant les questions figées et le résumé d'accès effectif) via `DbalInterviewLeadFinder`.
- `SearchInterviewsQuery` (`SearchInterviewsQueryHandler`) : vérifie `interview:read` + périmètre Lead, applique `InterviewSearchCriteria` (filtres `collaboratorId`, `profile`, `period`, `status`, `accessStatus`, `leadAccess`), exécute `DoctrineInterviewListProvider` et charge les métadonnées par lots via `DbalInterviewListMetadataDataLoader`.
- `GetInterviewAccessSummaryQuery` (`GetInterviewAccessSummaryHandler`) : vérifie `interview:read` + périmètre Lead et retourne `InterviewAccessSummaryView` via `DbalInterviewAccessSummaryFinder`.
- `ListInterviewAccessEventsQuery` (`ListInterviewAccessEventsHandler`) : vérifie `interview_access:read` + périmètre Lead et retourne `list<InterviewAccessEventView>` triée par `(occurred_at DESC, id DESC)` via `DbalInterviewAccessEventFinder`.
- `GetUnlockedSessionMetadataQuery` (`GetUnlockedSessionMetadataHandler`) : lecture interne après `UnlockInterviewAccessCommand` retournant `UnlockedSessionMetadataView` (`expiresAt`, `absoluteExpiresAt`).
- `GetCollaboratorInterviewQuery` (`GetCollaboratorInterviewHandler`) : vérifie `collaborator_interview:read` + `CollaboratorAccessScope` et retourne `CollaboratorInterviewView` via `DbalCollaboratorInterviewFinder`.
- `GetCollaboratorInterviewEntryQuery` (`GetCollaboratorInterviewEntryHandler`) : vérifie `collaborator_interview:read` + `CollaboratorAccessScope` et retourne `CollaboratorInterviewQuestionView` pour une entrée appartenant à l'entretien de la session.

### Événements de domaine (`event.bus`, transport asynchrone post-flush)

- `CollaboratorWasCreated` (`interview.collaborator_created`) : émis à la création d'un collaborateur (`aggregateId`, `displayName`, `profile`, `occurredOn`).
- `InterviewWasOpened` (`interview.interview_opened`) : émis à l'ouverture d'un entretien (`aggregateId`, `collaboratorId`, `collaboratorProfile`, `period`, `questionCount`, `templateCapturedAt`, `occurredOn`).
- `InterviewAccessWasGenerated` (`interview.access_generated`) : émis lors de la création initiale de l'accès (`aggregateId`, `interviewId`, `expiresAt`, `occurredOn`).
- `InterviewAccessPasswordWasReset` (`interview.access_password_reset`) : émis lors de la réinitialisation du mot de passe (`aggregateId`, `interviewId`, `credentialVersion`, `occurredOn`).
- `InterviewAccessWasRevoked` (`interview.access_revoked`) : émis lors de la révocation d'un accès (`aggregateId`, `interviewId`, `credentialVersion`, `occurredOn`).
- `InterviewAccessWasRegenerated` (`interview.access_regenerated`) : émis lors de la régénération du lien (`aggregateId`, `interviewId`, `passwordChanged`, `credentialVersion`, `expiresAt`, `occurredOn`).
- `InterviewWasAccessedByCollaborator` (`interview.accessed_by_collaborator`) : émis lorsqu'un collaborateur déverrouille son accès (`aggregateId`, `collaboratorId`, `occurredOn`).

### Journalisation d'audit hors transaction

`DbalInterviewAccessEventRecorder` implémente `InterviewAccessEventRecorderInterface` et ouvre une connexion DBAL dédiée hors de la transaction Doctrine ORM de `command.bus`. Les événements de sécurité (`ACCESS_AUTH_FAILED`, `ACCESS_AUTH_BLOCKED`) persistent ainsi en base même lorsque le handler lève une exception provoquant le rollback de la transaction principale. Le service implémente `ResetInterface` pour fermer sa connexion dédiée entre deux requêtes en mode worker FrankenPHP.

## 4. Endpoints HTTP et contrats

### Endpoints Lead (authentification `X-Auth-*` et `X-Auth-Role: LEAD`)

Les écritures qui relisent la ressource ou le résumé d'accès dans la même requête exigent également la permission `:read` correspondante afin d'échouer en `403` avant toute transaction Doctrine.

| Méthode et route | Permissions `#[RequirePermission]` | Entrée / Sortie | Codes HTTP |
| --- | --- | --- | --- |
| `GET /api/collaborators` | `collaborator:read` | Paramètre query optionnel `active` (`true` ou `false`) ; Sortie : `CollaboratorView[]` | `200`, `401`, `403`, `422` |
| `GET /api/collaborators/{id}` | `collaborator:read` | Paramètre `id` (UUID) ; Sortie : `CollaboratorView` | `200`, `400`, `401`, `403`, `404` |
| `POST /api/collaborators` | `collaborator:create`, `collaborator:read` | Entrée : `CreateCollaboratorPayload` ; Sortie : `CollaboratorView` + en-tête `Location` | `201`, `400`, `401`, `403`, `409`, `422` |
| `GET /api/interviews/{id}` | `interview:read` | Paramètre `id` (UUID) ; Sortie : `InterviewLeadView` | `200`, `400`, `401`, `403`, `404` |
| `POST /api/interviews` | `interview:create`, `interview:read` | Entrée : `OpenInterviewPayload` ; Sortie : `InterviewLeadView` + en-tête `Location` | `201`, `400`, `401`, `403`, `404`, `409`, `422` |
| `POST /api/interviews/search` | `interview:read` | Entrée : `SearchInterviewsPayload` ; Sortie : `{ items: InterviewListItemResponse[], total: int }` | `200`, `400`, `401`, `403`, `422` |
| `POST /api/interviews/{id}/access` | `interview_access:create`, `interview:read` | Paramètre `id` (UUID), Entrée optionnelle : `GenerateInterviewAccessPayload` ; Sortie : `GeneratedInterviewAccessView` | `201`, `400`, `401`, `403`, `404`, `409`, `422` |
| `POST /api/interviews/{id}/access/reset-password` | `interview_access:update`, `interview:read` | Paramètre `id` (UUID), Entrée optionnelle : `ResetInterviewAccessPasswordPayload` ; Sortie : `ResetAccessPasswordView` | `200`, `400`, `401`, `403`, `404`, `409`, `422` |
| `POST /api/interviews/{id}/access/revoke` | `interview_access:update`, `interview:read` | Paramètre `id` (UUID) ; Sortie : `InterviewAccessSummaryView` | `200`, `400`, `401`, `403`, `404`, `409` |
| `POST /api/interviews/{id}/access/regenerate` | `interview_access:update`, `interview:read` | Paramètre `id` (UUID), Entrée optionnelle : `RegenerateInterviewAccessPayload` ; Sortie : `GeneratedInterviewAccessView` | `200`, `400`, `401`, `403`, `404`, `409`, `422` |
| `GET /api/interviews/{id}/access/events` | `interview_access:read` | Paramètre `id` (UUID) ; Sortie : `InterviewAccessEventView[]` | `200`, `400`, `401`, `403`, `404` |

### Endpoints Collaborateur (déverrouillage public puis session `Authorization: Bearer`)

Les réponses contenant un jeton de session ou le contenu de l'entretien collaborateur portent l'en-tête `Cache-Control: no-store`.

| Méthode et route | Accès / Permissions `#[RequirePermission]` | Entrée / Sortie | Codes HTTP |
| --- | --- | --- | --- |
| `POST /api/interview-access/{accessToken}/unlock` | Public (double verrou lien + mot de passe, anti-bruteforce) | Paramètre `accessToken`, Entrée : `UnlockInterviewAccessPayload` ; Sortie : `UnlockedInterviewSessionView` | `200`, `401`, `422`, `429` |
| `GET /api/collaborator/interview` | `collaborator_interview:read` + `CollaboratorAccessScope` | Sortie : `CollaboratorInterviewView` | `200`, `401`, `403`, `404` |
| `PUT /api/collaborator/interview/entries/{entryId}/answer` | `collaborator_interview:update`, `collaborator_interview:read` + `CollaboratorAccessScope` | Paramètre `entryId` (UUID), Entrée : `UpdateCollaboratorAnswerPayload` ; Sortie : `CollaboratorInterviewQuestionView` | `200`, `400`, `401`, `403`, `404`, `409`, `422` |
| `POST /api/collaborator/interview/logout` | `collaborator_interview:read` + `CollaboratorAccessScope` | Sans corps ; révoque la session `Bearer` courante | `204`, `401`, `403` |

Les schémas complets de requête et de réponse sont exposés par `GET /api/doc.json` (`castor sf nelmio:apidoc:dump --format=json`) et les contrats inter-services sont vérifiés dans `tests/Contract/`.

## 5. Codes d'erreur RFC 9457

Les exceptions métier du contexte sont converties en réponses `application/problem+json` par `InterviewDomainExceptionResolver` (`#[AsTaggedItem(priority: 85)]`, implémentant `HttpHeadersAwareProblemInterface`) et documentées par `InterviewProblemTypeProvider` (`InterviewProblemType`).

| Code | Slug (`/problems/{slug}`) | Statut HTTP | Condition |
| --- | --- | --- | --- |
| `invalid_collaborator_id` | `invalid-collaborator-id` | `400` | Identifiant de collaborateur au format UUID invalide. |
| `invalid_interview_id` | `invalid-interview-id` | `400` | Identifiant d'entretien au format UUID invalide. |
| `invalid_interview_entry_id` | `invalid-interview-entry-id` | `400` | Identifiant d'entrée de question au format UUID invalide. |
| `invalid_interview_access_id` | `invalid-interview-access-id` | `400` | Identifiant d'accès au format UUID invalide. |
| `invalid_interview_access_event_id` | `invalid-interview-access-event-id` | `400` | Identifiant d'événement d'audit au format UUID invalide. |
| `invalid_interview_access_session_id` | `invalid-interview-access-session-id` | `400` | Identifiant de session collaborateur au format UUID invalide. |
| `invalid_collaborator_profile` | `invalid-collaborator-profile` | `400` | Profil collaborateur absent ou différent de `BACK` et `FRONT`. |
| `unauthorized` | `unauthorized` | `401` | Échec d'authentification (`InterviewAccessAuthenticationFailedException`, message uniforme `Authentication failed.` sans fuite d'état du lien), session expirée/révoquée ou combinaison interdite `Authorization` + `X-Auth-*`. |
| `collaborator_not_found` | `collaborator-not-found` | `404` | Aucun collaborateur ne correspond à l'identifiant fourni. |
| `interview_not_found` | `interview-not-found` | `404` | Aucun entretien ne correspond à l'identifiant fourni. |
| `interview_entry_not_found` | `interview-entry-not-found` | `404` | Aucune entrée de question ne correspond à `(entryId, interviewId)`. |
| `collaborator_name_already_exists` | `collaborator-name-already-exists` | `409` | Un collaborateur existe déjà avec le même nom normalisé. |
| `interview_already_exists_for_period` | `interview-already-exists-for-period` | `409` | Un entretien existe déjà pour ce collaborateur et cette période normalisée. |
| `interview_access_not_active` | `interview-access-not-active` | `409` | L'accès demandé n'existe pas ou n'est pas dans l'état effectif `ACTIVE`. |
| `interview_access_already_exists` | `interview-access-already-exists` | `409` | Un accès existe déjà pour cet entretien (utiliser la régénération). |
| `interview_not_editable` | `interview-not-editable` | `409` | L'entretien n'est plus en statut `PREPARATION` pour la saisie collaborateur. |
| `invalid_collaborator_name` | `invalid-collaborator-name` | `422` | Nom de collaborateur vide ou supérieur à 120 caractères après `mb_trim()`. |
| `invalid_interview_period` | `invalid-interview-period` | `422` | Période d'entretien vide ou supérieure à 64 caractères après `mb_trim()`. |
| `invalid_access_password` | `invalid-access-password` | `422` | Mot de passe inférieur à 8 caractères ou supérieur à 128 caractères. |
| `invalid_access_expiration` | `invalid-access-expiration` | `422` | Date d'expiration invalide ou non strictement postérieure à l'instant courant. |
| `too_many_requests` | `too-many-requests` | `429` | Seuil anti-bruteforce atteint (`TooManyUnlockAttemptsException`), accompagné de l'en-tête HTTP `Retry-After` en secondes. |

## 6. Sécurité hybride (Lead et Collaborateur)

Le contexte combine deux parcours d'authentification sur le firewall stateless `main` (`config/packages/security.yaml`) et applique le moteur hybride d'[ADR-0007](../adr/0007-hybrid-authorization-rbac-rebac.md) en mode refus par défaut (*fail-closed*) :

- **Catalogue de nœuds RBAC (`src/Interview/Domain/Security/`)** : `InterviewPermissionNode` (`collaborator`, `interview`, `interview_access`, `collaborator_interview`) déclaré par `InterviewPermissionNodeProvider` (`app.permission_node_provider`).
- **Parcours Lead** :
  - Authentifié par `HeaderApiAuthenticator` avec `ActorRoleScopeDecoder` (`X-Auth-Role: LEAD`).
  - `InterviewLeadPermissionStrategy` traite `InterviewResourceContext` et exige `ActorRoleScope` avec `ActorRole::LEAD`.
  - **Parité mémoire et SQL** : `SearchInterviewsQueryHandler` initialise `InterviewSearchCriteria::$leadAccess` (par défaut `false`) depuis `ActorRoleScope::isLead()`, puis `InterviewQueryBuilder::withLeadAccess()` injecte `WHERE 1 = 0` si l'acteur n'est pas `LEAD`.
- **Parcours Collaborateur (`CollaboratorAccessSessionAuthenticator`)** :
  - Enregistré avant `HeaderApiAuthenticator` dans `config/packages/security.yaml` et déclenché dès la présence d'un en-tête `Authorization`.
  - **Protection anti-élévation** : si la requête contient à la fois `Authorization` et un en-tête commençant par `X-Auth-`, l'authenticator rejette immédiatement en `401` (`Authentication headers cannot be combined.`).
  - Exige exactement un en-tête au format strict `Bearer <token>` sans espace interne, hache le jeton via `HmacAccessTokenHasher`, puis vérifie que `InterviewAccess::effectiveStatus($now) === ACTIVE` et `InterviewAccessSession::isActive($now, $access->credentialVersion())`.
  - Prolonge le TTL glissant (`expires_at`, `last_seen_at`) par requête DBAL directe sur `interview_access_sessions` afin d'éviter tout `EntityManager::flush()` implicite pendant l'authentification.
  - Construit un `SecurityUser` dont les droits sont limités à `collaborator_interview:read` et `collaborator_interview:update`, porteur de `ActorRoleScope(COLLABORATOR)` et `CollaboratorAccessScope(collaboratorId, interviewId, sessionId)`.
  - `CollaboratorInterviewPermissionStrategy` évalue `CollaboratorInterviewResourceContext` et vérifie la présence d'`ActorRole::COLLABORATOR`, la présence de `CollaboratorAccessScope` et l'égalité stricte entre l'identifiant d'entretien du scope et la ressource demandée.
- **Anti-bruteforce et résistance aux attaques temporelles** :
  - `RateLimiterBruteforceProtector` applique deux fenêtres glissantes (`5` échecs / `15 minutes` par `(tokenHash, clientIp)` et `20` échecs / `15 minutes` par `clientIp`) protégées par `lock.factory` (`config/packages/rate_limiter.yaml`).
  - `SymfonyConstantTimePasswordVerifier` vérifie le mot de passe en temps constant et consomme un hash factice lorsque le lien n'existe pas ou n'est pas actif, empêchant toute énumération de jetons par mesure de temps de réponse.

## 7. Cas limites, persistance et rollback

- **Migrations PostgreSQL réversibles** :
  - `src/Migrations/Version20261229140947.php` : tables `collaborators` (`uniq_collaborators_normalized_name`), `interviews` (`uniq_interviews_collaborator_period`, `idx_interviews_status_created`, FK `ON DELETE RESTRICT` vers `collaborators`) et `interview_question_entries` (`idx_interview_entries_order`, FK `ON DELETE CASCADE` vers `interviews`).
  - `src/Migrations/Version20261229143230.php` : tables `interview_accesses` (`uniq_interview_accesses_token_hash`, contrainte unique sur `interview_id`, FK `ON DELETE CASCADE`) et `interview_access_events` (`idx_interview_access_events_interview_occurred`, colonne `metadata` en `JSONB`).
  - `src/Migrations/Version20261229180030.php` : table `interview_access_sessions` (`uniq_interview_access_sessions_token_hash`, `idx_interview_sessions_access_active`, `idx_interview_sessions_expires_at`, FK `ON DELETE CASCADE` vers `interview_accesses`).
- **Types DBAL personnalisés** : `collaborator_id` (`CollaboratorIdType`), `collaborator_name` (`CollaboratorNameType`), `interview_id` (`InterviewIdType`), `interview_period` (`InterviewPeriodType`), `interview_question_entry_id` (`InterviewQuestionEntryIdType`), `interview_access_id` (`InterviewAccessIdType`), `access_token_hash` (`AccessTokenHashType`), `interview_access_event_id` (`InterviewAccessEventIdType`) et `interview_access_session_id` (`InterviewAccessSessionIdType`).
- **Services stateful en mode worker FrankenPHP** : `DbalInterviewAccessEventRecorder` (connexion DBAL dédiée) et `DbalInterviewListMetadataDataLoader` (cache par requête de métadonnées de listing) implémentent `ResetInterface`.
- **Cas limites vérifiés** :
  - Toute tentative de modification d'une entrée appartenant à un autre entretien via `PUT /api/collaborator/interview/entries/{entryId}/answer` est filtrée par `(entryId, scope.interviewId)` dans le repository et retourne `404` (`interview_entry_not_found`) sans révéler l'existence de l'entrée cible.
  - Les réponses d'échec sur `POST /api/interview-access/{accessToken}/unlock` renvoient un statut `401` identique que le lien soit inconnu, expiré, révoqué ou que le mot de passe soit erroné.
  - Le filtre `accessStatus` de `POST /api/interviews/search` évalue l'expiration par rapport à l'horloge UTC courante à la fois dans `InterviewQueryBuilder::withAccessStatus()` et dans `DbalInterviewListMetadataDataLoader`.
  - L'exploitation des seuils anti-bruteforce, de la révocation d'urgence et de la rotation de `APP_SECRET` est détaillée dans [Runbook : Accès entretien collaborateur et anti-bruteforce](../ops/interview-access-and-bruteforce.md).
