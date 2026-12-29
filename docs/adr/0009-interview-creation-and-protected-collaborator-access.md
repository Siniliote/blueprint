# ADR-0009 : Création d'entretien et accès collaborateur protégé

**Statut** : Accepté<br>
**Date** : 2026-12-29<br>
**Stack cible** : PHP 8.5, Symfony 8.2, Doctrine ORM/DBAL, PostgreSQL, Symfony RateLimiter, Symfony Lock, chillerlan/php-qrcode, PHPArkitect<br>
**Couches impactées** : `Shared/*`, `QuestionCatalog/Infrastructure`, `Interview/*`, `Migrations`, `config/packages/*`<br>
**ADR liés** :

- [ADR-0001 : Gestion des erreurs API (RFC 9457)](0001-api-error-handling-rfc-9457.md)
- [ADR-0002 : Types Doctrine auto-configurés](0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0003 : Architecture CQRS et événements de domaine](0003-cqrs-and-domain-events-architecture.md)
- [ADR-0004 : Gestion explicite des erreurs (Result)](0004-functional-error-handling-result-and-validated-value-objects.md)
- [ADR-0006 : Conception des listings paginés et recherche multi-critères](0006-paginated-listings-and-search-architecture.md)
- [ADR-0007 : Architecture d'autorisation hybride (RBAC et périmètre ReBAC)](0007-hybrid-authorization-rbac-rebac.md)
- [ADR-0008 : Figeage par snapshot du référentiel de questions](0008-question-catalog-snapshot-freezing.md)

---

## 1. Contexte et problème

La fonctionnalité F2 (issue #5) permet au Lead Dev d'ouvrir un entretien pour un collaborateur sur une période donnée en figeant la trame active issue de `QuestionCatalog` (F1), de distribuer un accès individuel protégé (lien, mot de passe et QR code SVG), puis au collaborateur de déverrouiller cet accès pour consulter son entretien et saisir ses réponses de préparation.

Six contraintes structurantes encadrent la conception :

1. **Isolation stricte entre Bounded Contexts** : `Interview` doit consommer la trame active de `QuestionCatalog` sans importer de classes internes de `QuestionCatalog`, conformément aux règles `phparkitect.php`, tout en garantissant l'immutabilité historique des questions figées.
2. **Accès collaborateur sans compte applicatif préalable** : un collaborateur doit pouvoir accéder uniquement à son propre entretien à l'aide d'un lien individuel et d'un mot de passe, sans partager un compte global ni pouvoir atteindre l'entretien d'un autre collaborateur ou une route Lead.
3. **Distribution multi-canal du lien** : le Lead Dev doit pouvoir partager un lien direct et afficher ou imprimer un QR code vectoriel sans dépendance graphique système lourde.
4. **Résistance aux attaques par force brute et aux fuites temporelles** : l'endpoint public de déverrouillage ne doit pas permettre d'énumérer des jetons valides ni de tester des mots de passe en rafale, et doit conserver la trace des échecs même si la transaction ORM est annulée.
5. **Révocation immédiate** : une révocation d'accès, une régénération de lien ou une réinitialisation de mot de passe par le Lead Dev doit couper sans délai toutes les sessions collaborateur ouvertes.
6. **Étanchéité des données privées Lead** : les notes privées (`private_note`) et les brouillons de feedback (`lead_feedback_draft`) ne doivent jamais être exposés dans les réponses collaborateur.

---

## 2. Décision

### 2.1. Référentiel dédié `Collaborator` dans `Interview`

Le contexte `Interview` définit son propre agrégat `Collaborator` (`collaborators`) plutôt que de réutiliser `App\User\Domain\Entity\User`. `Collaborator` porte uniquement les attributs métier nécessaires à l'entretien (`display_name`, `normalized_name` unique, `profile` `BACK`/`FRONT`, `active`) et évite de coupler le domaine d'entretien au contexte d'exemple `User` ou d'imposer un compte utilisateur préalable aux collaborateurs.

### 2.2. Published Language `ActiveQuestionTemplateProviderInterface`

Pour isoler `Interview` de `QuestionCatalog`, un contrat Published Language est placé dans `src/Shared/Application/QuestionTemplate/` :

- `ActiveQuestionTemplateProviderInterface::captureForProfile(ActiveTemplateProfile): FrozenRoleTemplate` ;
- `ActiveTemplateProfile` (`BACK`, `FRONT`), `FrozenRoleTemplate` et `FrozenTemplateQuestion`.

`QuestionCatalog` implémente ce contrat dans `DbalActiveQuestionTemplateProvider` en réutilisant `TemplatePreviewFinderInterface` et `RoleTemplateSnapshot`. Lors de `OpenInterviewHandler`, `Interview` copie les valeurs de `FrozenTemplateQuestion` dans des entités `InterviewQuestionEntry` (`interview_question_entries`) sans clé étrangère vers `questions` ou `question_themes`.

Les primitives de sécurité partagées entre plusieurs contextes (`ActorRole`, `ActorRoleScope` et `ActorRoleScopeDecoder`) sont promues de `QuestionCatalog` vers `Shared`, complétées par `CollaboratorAccessScope`.

### 2.3. QR code SVG en PHP pur via `chillerlan/php-qrcode`

La génération du QR code est assurée côté serveur par `SvgQrCodeGenerator` à l'aide de `chillerlan/php-qrcode` (`QRMarkupSVG`, correction d'erreur `EccLevel::M`). Elle retourne à la fois le balisage SVG brut et une data URI `data:image/svg+xml;base64,...`, sans dépendre d'extensions système telles que GD ou Imagick.

### 2.4. Protection anti-bruteforce et vérification en temps constant

Le déverrouillage public (`POST /api/interview-access/{accessToken}/unlock`) repose sur deux composants Symfony officiels (`symfony/rate-limiter` et `symfony/lock`) encapsulés derrière des contrats dans `Shared` :

- `BruteforceProtectorInterface` implémenté par `RateLimiterBruteforceProtector` avec deux limiteurs à fenêtre glissante configurés dans `config/packages/rate_limiter.yaml` :
  - `interview_access_unlock_token_ip` : `5` échecs par `15 minutes` par empreinte SHA-256 de `(tokenHash, clientIp)` ;
  - `interview_access_unlock_ip` : `20` échecs par `15 minutes` par empreinte SHA-256 de `clientIp` ;
  - synchronisation des compteurs par `lock.factory` (`config/packages/lock.yaml`).
- `ConstantTimePasswordVerifierInterface` implémenté par `SymfonyConstantTimePasswordVerifier` (hasher `interview_access: 'auto'`) : exécute systématiquement une vérification de mot de passe, y compris contre un hash factice lorsque le lien est absent ou inactif, et produit une réponse `401` uniforme.
- En cas de dépassement de seuil, `TooManyUnlockAttemptsException` est convertie par `InterviewDomainExceptionResolver` en erreur RFC 9457 `ProblemType::TooManyRequests` (`429`), avec propagation de l'en-tête HTTP `Retry-After` via `HttpHeadersAwareProblemInterface` et `ChainProblemResolver::resolveHeaders()`.

### 2.5. Session collaborateur stateless `Authorization: Bearer` bornée et révocable

Un déverrouillage réussi crée une `InterviewAccessSession` persistée (`interview_access_sessions`) portant le condensat HMAC-SHA256 du jeton de session (`HmacAccessTokenHasher`), la version de secrets `credential_version` de l'`InterviewAccess` et deux échéances :

- TTL glissant de 30 minutes (`SLIDING_TTL_SECONDS = 1800`), renouvelé par `UPDATE` DBAL direct à chaque requête authentifiée sans déclencher `EntityManager::flush()` ;
- TTL absolu de 2 heures (`ABSOLUTE_TTL_SECONDS = 7200`), plafond non dépassable.

`CollaboratorAccessSessionAuthenticator` (enregistré avant `HeaderApiAuthenticator` sur le firewall stateless `main`) :

- interdit la combinaison d'un en-tête `Authorization` avec tout en-tête `X-Auth-*` (rejet `401` anti-élévation) ;
- vérifie l'état `ACTIVE` de l'accès, la validité temporelle de la session et l'égalité de `credential_version` ;
- injecte un `SecurityUser` limité à `collaborator_interview:read` et `collaborator_interview:update`, porteur de `ActorRoleScope(COLLABORATOR)` et `CollaboratorAccessScope(collaboratorId, interviewId, sessionId)`.

Toute révocation, régénération ou réinitialisation de mot de passe incrémente `credential_version` et révoque immédiatement les sessions actives via `revokeAllActiveByAccessId()`. `CollaboratorInterviewPermissionStrategy` vérifie ensuite sur chaque requête que l'entretien ciblé correspond exactement à `CollaboratorAccessScope::interviewId()`.

### 2.6. Journalisation d'audit DBAL hors transaction ORM

`DbalInterviewAccessEventRecorder` écrit dans `interview_access_events` (`metadata` en `JSONB`) via une connexion DBAL indépendante de celle utilisée par la transaction `doctrine_transaction` de `command.bus`. Les événements `ACCESS_AUTH_FAILED` et `ACCESS_AUTH_BLOCKED` sont ainsi conservés même lorsque `UnlockInterviewAccessHandler` lève une exception annulant la transaction principale. Le service implémente `ResetInterface` pour fermer proprement cette connexion en mode worker FrankenPHP.

### 2.7. Projection SQL étanche pour la vue collaborateur

`DbalCollaboratorInterviewFinder` construit explicitement ses requêtes SQL sans jamais sélectionner `lead_feedback_draft` ni `private_note`. Une expression SQL `CASE WHEN e.lead_feedback_visibility = 'SHARED' THEN e.lead_feedback_shared ELSE NULL END` garantit que les brouillons ne quittent jamais PostgreSQL et ne sont représentés que par `feedbackStatus = IN_PROGRESS` et `sharedFeedback = null`.

---

## 3. Conséquences

### Positives

- `Interview` et `QuestionCatalog` restent découplés et conformes aux règles d'architecture `phparkitect.php`.
- Les secrets d'accès (lien, mot de passe, jeton de session) ne sont jamais persistés en clair et la révocation de session prend effet dès la requête suivante.
- Les tentatives de force brute restent journalisées et bloquées de manière déterministe avec un en-tête `Retry-After` conforme à RFC 9457.
- La séparation des colonnes au niveau SQL rend impossible une fuite accidentelle de `private_note` ou `lead_feedback_draft` par erreur de sérialisation.

### Négatives / Coûts

- Le déverrouillage et chaque requête collaborateur effectuent une lecture en base sur `interview_access_sessions` et une mise à jour DBAL de `expires_at` / `last_seen_at`.
- Le hachage HMAC-SHA256 des jetons lie leur validité à `APP_SECRET` : une rotation de ce secret invalide les liens et sessions existants et impose une régénération opérationnelle documentée dans `docs/ops/interview-access-and-bruteforce.md`.
- La connexion DBAL dédiée de `DbalInterviewAccessEventRecorder` consomme une connexion PostgreSQL supplémentaire lorsqu'un événement d'accès est enregistré.

### Risques et mitigations

- **Combinaison malveillante d'en-têtes `Authorization` et `X-Auth-*`** : `CollaboratorAccessSessionAuthenticator` s'exécute avant `HeaderApiAuthenticator` et rejette en `401` dès qu'un en-tête `X-Auth-*` accompagne `Authorization`.
- **Fuite d'état d'un lien lors du déverrouillage** : vérification de mot de passe systématique en temps constant (`SymfonyConstantTimePasswordVerifier`) et message `401` unique `Authentication failed.`.
- **Conservation d'état entre requêtes sous FrankenPHP** : implémentation de `ResetInterface` sur `DbalInterviewAccessEventRecorder` et `DbalInterviewListMetadataDataLoader`.
- **Désynchronisation du rate limiter en déploiement multi-instances** : documentation dans le runbook d'exploitation de la configuration d'un pool `cache.rate_limiter` et d'un `LOCK_DSN` partagés en production.

---

## 4. Alternatives envisagées

- **Import direct de `QuestionCatalog` dans `Interview`** : rejeté. Viole l'isolation entre Bounded Contexts vérifiée par `phparkitect.php` et couple le cycle de vie des deux domaines.
- **Création d'un compte `User` obligatoire par collaborateur** : rejeté. Impose un parcours d'inscription et de gestion de comptes non demandé par F2 et couple le domaine métier au contexte d'exemple `User`.
- **Jeton JWT purement stateless sans table `interview_access_sessions`** : rejeté. Ne permet pas la révocation immédiate sur incident ni le contrôle fiable du TTL glissant de 30 minutes couplé au TTL absolu de 2 heures sans maintenir de toute façon une liste de révocation serveur.
- **Génération du QR code côté frontend ou via GD / Imagick** : rejeté. La génération serveur en SVG pur PHP via `chillerlan/php-qrcode` évite toute dépendance système supplémentaire et fournit un contrat identique à tous les clients API.
- **Journalisation d'audit dans la transaction Doctrine ORM** : rejeté. Les exceptions `401` et `429` déclenchent le rollback du middleware `doctrine_transaction`, ce qui effacerait les événements `ACCESS_AUTH_FAILED` et `ACCESS_AUTH_BLOCKED`.
- **Masquage des notes privées uniquement par groupes de sérialisation Symfony** : rejeté. Exclure les colonnes dès la projection SQL dans `DbalCollaboratorInterviewFinder` garantit que les données sensibles ne sont même pas chargées en mémoire applicative.

---

## 5. Plan de mise en œuvre

- **Tranche 1 (Cœur `Interview`, promotion `Shared` et figeage F1 -> F2)** : promouvoir `ActorRole` / `ActorRoleScope` / `ActorRoleScopeDecoder` dans `Shared`, créer le Published Language `ActiveQuestionTemplateProviderInterface` et `DbalActiveQuestionTemplateProvider`, implémenter `Collaborator`, `Interview`, `InterviewQuestionEntry`, la recherche paginée et la migration `Version20261229140947`.
- **Tranche 2 (Accès protégé, QR code SVG et audit Lead)** : ajouter `chillerlan/php-qrcode`, implémenter `InterviewAccess`, `InterviewAccessEvent`, `HmacAccessTokenHasher`, `SymfonyAccessPasswordHasher`, `CryptoAccessSecretGenerator`, `SvgQrCodeGenerator`, `DbalInterviewAccessEventRecorder`, les endpoints Lead `/api/interviews/{id}/access*` et la migration `Version20261229143230`.
- **Tranche 3 (Déverrouillage anti-bruteforce, sessions collaborateur et documentation)** : ajouter `symfony/rate-limiter` et `symfony/lock`, implémenter `CollaboratorAccessScope`, `RateLimiterBruteforceProtector`, `SymfonyConstantTimePasswordVerifier`, `ProblemType::TooManyRequests`, `HttpHeadersAwareProblemInterface`, `InterviewAccessSession`, `CollaboratorAccessSessionAuthenticator`, `CollaboratorInterviewPermissionStrategy`, `DbalCollaboratorInterviewFinder`, les endpoints collaborateur, la migration `Version20261229180030` et la documentation Docs-as-Code.

---

## Références dans le dépôt

- `docs/domain/interview.md`
- `docs/ops/interview-access-and-bruteforce.md`
- `src/Shared/Application/QuestionTemplate/ActiveQuestionTemplateProviderInterface.php`
- `src/QuestionCatalog/Infrastructure/QuestionTemplate/DbalActiveQuestionTemplateProvider.php`
- `src/Shared/Domain/Security/CollaboratorAccessScope.php`
- `src/Shared/Infrastructure/Security/RateLimiterBruteforceProtector.php`
- `src/Shared/Infrastructure/Security/SymfonyConstantTimePasswordVerifier.php`
- `src/Shared/Infrastructure/Resolver/HttpHeadersAwareProblemInterface.php`
- `src/Interview/Domain/Entity/Collaborator.php`
- `src/Interview/Domain/Entity/Interview.php`
- `src/Interview/Domain/Entity/InterviewQuestionEntry.php`
- `src/Interview/Domain/Entity/InterviewAccess.php`
- `src/Interview/Domain/Entity/InterviewAccessSession.php`
- `src/Interview/Domain/Entity/InterviewAccessEvent.php`
- `src/Interview/Infrastructure/QrCode/SvgQrCodeGenerator.php`
- `src/Interview/Infrastructure/Security/CollaboratorAccessSessionAuthenticator.php`
- `src/Interview/Infrastructure/Security/HmacAccessTokenHasher.php`
- `src/Interview/Infrastructure/Persistence/Doctrine/DbalInterviewAccessEventRecorder.php`
- `src/Interview/Infrastructure/Persistence/Doctrine/Finder/DbalCollaboratorInterviewFinder.php`
- `config/packages/rate_limiter.yaml`
- `config/packages/lock.yaml`
- `config/packages/security.yaml`
- `src/Migrations/Version20261229140947.php`
- `src/Migrations/Version20261229143230.php`
- `src/Migrations/Version20261229180030.php`
