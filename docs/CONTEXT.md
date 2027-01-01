# CONTEXT.md

Contexte métier et produit de ce dépôt. Les agents lisent ce fichier pour comprendre les objectifs produit, le vocabulaire métier, les acteurs et les règles de gestion avant d'interpréter une issue, rédiger un plan, implémenter une fonctionnalité ou publier de la documentation.

Les conventions techniques se trouvent dans [AGENTS.md](../AGENTS.md). Les outils externes, identifiants et contacts de l'équipe se trouvent dans [docs/PROJECT.md](PROJECT.md). Les détails d'architecture logicielle se trouvent dans [docs/architecture.md](architecture.md).

## 1. Présentation du produit

Blueprint est une base d'API Symfony structurée en Domain-Driven Design (DDD) et CQRS. Remplacer ou compléter cette section avec la mission produit, le périmètre et les exclusions au fur et à mesure de l'ajout de fonctionnalités métier.

- **Objectif principal** : `<A_COMPLETER>`
- **Hors périmètre** : `<A_COMPLETER>`

## 2. Acteurs et personas

| Acteur | Description | Interactions principales |
| --- | --- | --- |
| Consommateur API | Service externe ou client frontend appelant l'API HTTP | Manipule les ressources métier via les endpoints `/api/*` |
| Lead Dev | Responsable technique d'équipe (rôle `LEAD`) | Administre le référentiel de thèmes et de questions d'entretien (`QuestionCatalog`), gère les collaborateurs, ouvre les entretiens figés et contrôle les accès collaborateur (`Interview`) |
| Collaborateur Back / Front | Membre de l'équipe technique (rôle `COLLABORATOR`) | Déverrouille son accès protégé individuel (`Interview`), consulte son entretien figé et saisit ses réponses de préparation ; n'a aucun accès au référentiel `QuestionCatalog` ni aux données privées Lead |
| CTO | Direction technique (rôle `CTO`) | Consulte les vues de pilotage autorisées ; n'a aucun accès au référentiel `QuestionCatalog` |

## 3. Langage ubiquitaire (Glossaire)

Utiliser ces termes exacts dans le code, les issues, les plans et la documentation externe.

| Terme | Bounded Context | Définition |
| --- | --- | --- |
| User | `User` | Agrégat de référence représentant un compte identifié par un UUID v7 (`UserId`) et une adresse email unique (`Email`). |
| Domain Event | `Shared` | Fait immuable enregistré par un agrégat après un changement d'état et distribué de manière asynchrone après persistance. |
| Problem | `Shared` | Représentation standardisée d'erreur au format RFC 9457 retournée par les endpoints `/api/*`. |
| Permission | `Shared` | Couple immuable associant un nœud métier (`PermissionNodeInterface`) et une `Action` (`create`, `read`, `update`, `delete`) pour le contrôle RBAC. |
| SecurityScope | `Shared` | Périmètre serveur typé (`SecurityScopeInterface`) porté par `AuthenticatedSubject` pour le contrôle d'accès ReBAC en mémoire et le filtrage SQL des listings. |
| QuestionTheme | `QuestionCatalog` | Agrégat regroupant des questions d'entretien, identifié par `ThemeId`, doté d'un nom unique normalisé (`ThemeName`), d'un ordre (`DisplayOrder`) et d'une visibilité (`VISIBLE` ou `HIDDEN`). |
| Question | `QuestionCatalog` | Agrégat représentant une question d'entretien rattachée à un `QuestionTheme`, caractérisée par `QuestionLabel`, `RoleTarget`, `required`, `DisplayOrder` et `QuestionStatus` (`ACTIVE` ou `INACTIVE`). |
| RoleTarget | `QuestionCatalog` | Cible d'une question dans le référentiel : `ALL` (commune), `BACK` (spécifique Back) ou `FRONT` (spécifique Front). |
| TemplateProfile | `QuestionCatalog` | Profil d'entretien pour lequel une trame active est assemblée : `BACK` (questions `ALL` et `BACK`) ou `FRONT` (questions `ALL` et `FRONT`). |
| RoleTemplateSnapshot | `QuestionCatalog` | Capture immuable par valeur d'une trame active pour un `TemplateProfile` à un instant donné (`capturedAt`), composée de `TemplateQuestionSnapshot`, afin de figer les entretiens sans dépendance rétroactive au référentiel. |
| ActorRoleScope | `Shared` | Périmètre serveur (`SecurityScopeInterface`) transportant `ActorRole` (`LEAD`, `COLLABORATOR`, `CTO`), décodé depuis `X-Auth-Role` pour contrôler l'accès par rôle dans `QuestionCatalog` et `Interview`. |
| CollaboratorAccessScope | `Shared` | Périmètre serveur (`SecurityScopeInterface`) portant `collaboratorId`, `interviewId` et `sessionId`, délivré par `CollaboratorAccessSessionAuthenticator` pour isoler chaque session collaborateur sur un seul entretien. |
| Collaborator | `Interview` | Agrégat représentant un membre de l'équipe technique interviewé, identifié par `CollaboratorId`, doté d'un `CollaboratorName` unique normalisé et d'un `CollaboratorProfile` (`BACK` ou `FRONT`). |
| Interview | `Interview` | Agrégat représentant un entretien individuel ouvert pour un `Collaborator` et une `InterviewPeriod` unique normalisée, portant son statut (`PREPARATION`, `IN_PROGRESS`, `CLOSED`) et sa trame figée de questions. |
| InterviewQuestionEntry | `Interview` | Entité enfant d'un `Interview` stockant la copie figée par valeur d'une question issue de `QuestionCatalog`, la réponse de préparation du collaborateur, les champs de feedback Lead (`NONE`, `DRAFT`, `SHARED`) et la note privée Lead. |
| InterviewAccess | `Interview` | Agrégat gérant l'accès individuel protégé d'un entretien (condensat HMAC-SHA256 du lien, hash du mot de passe, `credential_version`, expiration optionnelle et statut `ACTIVE` / `REVOKED` / `EXPIRED`). |
| InterviewAccessSession | `Interview` | Entité représentant une session collaborateur `Authorization: Bearer` issue d'un déverrouillage réussi, bornée par un TTL glissant de 30 minutes et un TTL absolu de 2 heures, et révocable immédiatement. |

## 4. Bounded Contexts

Chaque Bounded Context est isolé sous `api/src/<Context>/`. Lorsqu'un Bounded Context devient complexe, documenter ses règles détaillées, workflows et invariants dans `docs/domain/<context>.md` et ajouter le lien dans le tableau ci-dessous.

| Bounded Context | Emplacement du code | Statut | Résumé | Documentation détaillée |
| --- | --- | --- | --- | --- |
| `Shared` | `api/src/Shared/` | Actif | Noyau partagé : bus CQRS, primitives domaine, `Result`, autorisation hybride RBAC / ReBAC, catalogue d'erreurs RFC 9457 | [docs/domain/shared.md](domain/shared.md) |
| `User` | `api/src/User/` | Exemple | Bounded Context de référence pour le CRUD utilisateur (création, lecture, mise à jour, suppression, liste et recherche paginée) | [docs/domain/user.md](domain/user.md) |
| `QuestionCatalog` | `api/src/QuestionCatalog/` | Actif | Référentiel de thèmes et de questions d'entretien par rôle cible, prévisualisation de trame active et figeage par snapshot immuable | [docs/domain/question-catalog.md](domain/question-catalog.md) |
| `Interview` | `api/src/Interview/` | Actif | Gestion des collaborateurs, ouverture d'entretiens avec figeage par valeur, accès protégé individuel (lien, mot de passe, QR code SVG), déverrouillage anti-bruteforce, sessions bornées et préparation collaborateur | [docs/domain/interview.md](domain/interview.md) |

## 5. Règles métier transverses

- **Identifiants** : les agrégats utilisent des identifiants UUID v7.
- **Validation** : la validation domaine agrège toutes les violations avant d'échouer, au lieu de s'arrêter à la première erreur.
- **Erreurs API** : toutes les erreurs `/api/*` retournent un payload structuré RFC 9457 documenté sous `/problems`.
- **Autorisation** : les endpoints protégés appliquent un contrôle déclaratif RBAC (`#[RequirePermission]`) et un contrôle de périmètre serveur (`SecurityScopes`) dans les handlers ou les filtres SQL, en mode refus par défaut (*fail-closed*).
- **Règles spécifiques au produit** : `<A_COMPLETER>`

## 6. Segmentation d'un contexte complexe

Garder `CONTEXT.md` concis afin que chaque agent puisse le charger à faible coût. Suivre ces règles lorsque la documentation métier grandit :

1. Créer un fichier par Bounded Context ou par workflow métier majeur dans `docs/domain/` (par exemple `docs/domain/billing.md`, `docs/domain/onboarding-flow.md`).
2. Conserver `CONTEXT.md` comme index principal avec un résumé en une ligne et un lien vers chaque fichier de `docs/domain/`.
3. Ajouter tout nouveau terme métier dans le glossaire ci-dessus afin que tous les agents partagent le même vocabulaire.
4. Lors de l'analyse d'une issue, lire d'abord `CONTEXT.md`, puis lire uniquement les fichiers `docs/domain/*.md` concernés par les Bounded Contexts impactés.
