# Runbook : Accès entretien collaborateur et anti-bruteforce

- **Statut** : Actif
- **Périmètre** : Local, Staging, Production
- **Fichiers concernés** : `config/services.yaml`, `config/packages/rate_limiter.yaml`, `config/packages/lock.yaml`, `config/packages/security.yaml`, `src/Interview/Infrastructure/Security/`, `src/Shared/Infrastructure/Security/`

## 1. Objectif et prérequis

Ce runbook décrit la configuration et les interventions d'exploitation liées aux accès individuels collaborateur du Bounded Context `Interview` :

- paramétrage de l'URL publique des liens d'accès et des seuils anti-bruteforce ;
- révocation, régénération ou réinitialisation d'urgence d'un accès compromis ;
- audit des tentatives d'accès et diagnostic d'un blocage `429 Too Many Requests` ;
- gestion de l'impact d'une rotation de `APP_SECRET`.

Prérequis :

- un jeton ou des en-têtes d'authentification Lead (`X-Auth-Role: LEAD`) disposant des permissions `interview:read`, `interview_access:read` et `interview_access:update` ;
- l'identifiant UUID de l'entretien concerné (`{id}`) ;
- un accès aux logs applicatifs Monolog en cas de diagnostic réseau ou proxy.

## 2. Configuration et variables d'environnement

| Variable | Obligatoire | Description | Valeur par défaut / Source |
| --- | --- | --- | --- |
| `COLLABORATOR_ACCESS_BASE_URL` | Non | URL de base utilisée par `ConfiguredAccessUrlBuilder` pour construire les liens et QR codes collaborateur (`<base>/<plainAccessToken>`). | Paramètre `default_collaborator_access_base_url` dans `config/services.yaml` : `https://localhost/interview-access` |
| `APP_SECRET` | Oui | Clé secrète Symfony (`%kernel.secret%`) utilisée par `HmacAccessTokenHasher` pour calculer le `token_hash` HMAC-SHA256 des liens d'accès et des sessions `Bearer`. | Variable d'environnement ou coffre Symfony (`secrets:set`) |
| `LOCK_DSN` | Oui | Backend de verrou distribué utilisé par `lock.factory` (`config/packages/lock.yaml`) pour sérialiser les accès concurrents aux compteurs du rate limiter. | Variable d'environnement (`flock` en local ; stockage partagé recommandé en production) |

Ne jamais inscrire de valeur secrète dans ce document ni dans les tickets d'incident.

### Seuils anti-bruteforce (`config/packages/rate_limiter.yaml`)

`RateLimiterBruteforceProtector` consomme deux limiteurs Symfony configurés avec la politique `sliding_window`, le verrou `lock.factory` et le pool de cache par défaut `cache.rate_limiter` :

| Limiteur | Clé de compartiment | Seuil | Fenêtre |
| --- | --- | --- | --- |
| `interview_access_unlock_token_ip` | `sha256(tokenHash + "\0" + clientIp)` | `5` échecs | `15 minutes` |
| `interview_access_unlock_ip` | `sha256(clientIp)` | `20` échecs | `15 minutes` |

Points d'attention en déploiement multi-instances :

- En production avec plusieurs workers ou conteneurs, configurer `cache.rate_limiter` (via le backend `cache.app` ou un pool dédié) et `LOCK_DSN` sur un stockage partagé (par exemple Redis ou PostgreSQL) afin que les compteurs ne soient pas isolés par nœud.
- Si l'application est exposée derrière un reverse proxy, vérifier `TRUSTED_PROXIES` afin que `Request::getClientIp()` reflète l'adresse IP réelle du client et non celle du proxy (sinon 20 échecs cumulés bloquent tous les collaborateurs).

## 3. Procédure

### 3.1. Révoquer immédiatement un accès compromis

Utiliser cette action si un lien ou un QR code a été transmis au mauvais destinataire ou si un accès doit être coupé sans réouverture immédiate.

1. Appeler `POST /api/interviews/{id}/access/revoke` avec les identifiants Lead (`interview_access:update` et `interview:read`).
2. Vérifier que la réponse `200` retourne `status: "REVOKED"` et un horodatage `revokedAt`.

Effets immédiats : l'accès passe à l'état `REVOKED`, `credential_version` est incrémenté, toutes les sessions actives sont révoquées (`revocation_reason = access_revoked`) et un événement `ACCESS_REVOKED` est enregistré dans `interview_access_events`.

### 3.2. Régénérer un lien et un QR code en urgence

Utiliser cette action si le lien a fuité mais que le collaborateur doit conserver l'accès à son entretien.

1. Appeler `POST /api/interviews/{id}/access/regenerate` avec les identifiants Lead (`interview_access:update` et `interview:read`).
2. Fournir un nouveau champ `password` dans le payload si le mot de passe est également suspecté d'être compromis, et optionnellement une nouvelle date `expiresAt` au format ISO-8601 UTC dans le futur.
3. Transmettre au collaborateur le nouveau couple `accessUrl` (ou QR code SVG) et mot de passe retourné dans la réponse `200`.

Effets immédiats : l'ancien `token_hash` est remplacé, `credential_version` est incrémenté, l'accès repasse à `ACTIVE`, toutes les sessions existantes sont révoquées (`revocation_reason = access_regenerated`) et un événement `ACCESS_REGENERATED` est enregistré.

### 3.3. Réinitialiser le mot de passe d'urgence

Utiliser cette action si seul le mot de passe a été oublié ou divulgué et que l'accès est toujours `ACTIVE`.

1. Appeler `POST /api/interviews/{id}/access/reset-password` avec les identifiants Lead (`interview_access:update` et `interview:read`), avec un champ `password` explicite (8 à 128 caractères) ou un corps vide `{}` pour générer un mot de passe temporaire de 16 caractères.
2. Récupérer `generatedPassword` dans la réponse `200` (si aucun mot de passe n'a été fourni) et le communiquer au collaborateur par un canal séparé du lien.

Effets immédiats : le mot de passe est remplacé, `credential_version` est incrémenté, toutes les sessions existantes sont révoquées (`revocation_reason = password_reset`) et un événement `PASSWORD_RESET` est enregistré.

## 4. Vérification et observabilité

1. Consulter le journal d'audit de l'entretien via `GET /api/interviews/{id}/access/events` (permission `interview_access:read`, trié par `occurred_at DESC, id DESC`).
2. Confirmer la présence de l'événement attendu (`ACCESS_REVOKED`, `ACCESS_REGENERATED` ou `PASSWORD_RESET`) avec `actorIdentifier`, `actorRole` et `metadata`.
3. Pour diagnostiquer un soupçon de force brute, rechercher les séries de `ACCESS_AUTH_FAILED` suivies de `ACCESS_AUTH_BLOCKED` (les métadonnées portent `clientIp` et `retryAfterSeconds`). Les tentatives sur un jeton inconnu restent enregistrées dans `interview_access_events` avec `interview_id = NULL`.
4. Vérifier qu'une ancienne session `Bearer` renvoie désormais `401` (`unauthorized`) sur `GET /api/collaborator/interview`.
5. Vérifier dans les logs applicatifs (`ProblemInstanceListener`) les entrées `problem.code = too_many_requests` (`429`) ou `problem.code = unauthorized` (`401`).

## 5. Retour arrière et gestion d'incident

### Impact d'une rotation de `APP_SECRET`

`HmacAccessTokenHasher` utilise `%kernel.secret%` (`APP_SECRET`) comme clé HMAC-SHA256 pour calculer `token_hash` sur `interview_accesses` et `interview_access_sessions`.

Conséquence directe d'une rotation de `APP_SECRET` :

- Tous les liens collaborateur existants deviennent immédiatement invalides lors du déverrouillage (`401`), car le condensat HMAC recalculé ne correspond plus au `token_hash` stocké en base.
- Toutes les sessions collaborateur `Authorization: Bearer` actives sont immédiatement rejetées en `401`.

Procédure de reprise après rotation de `APP_SECRET` :

1. Identifier les entretiens disposant d'un accès actif via `POST /api/interviews/search` avec le filtre `query.accessStatus = "ACTIVE"`.
2. Pour chaque entretien concerné, exécuter `POST /api/interviews/{id}/access/regenerate` afin de recalculer un nouveau `token_hash` avec le nouvel `APP_SECRET` et obtenir un nouveau lien et QR code.
3. Transmettre les nouveaux liens aux collaborateurs concernés (les mots de passe restent valides tant qu'ils ne sont pas modifiés, car ils utilisent `password_hash` géré par le hasher Symfony `interview_access` et non `APP_SECRET`).

### Symptômes connus et résolution

- **Blocage `429 Too Many Requests` pour un collaborateur légitime** : vérifier l'en-tête `Retry-After` (au maximum 15 minutes sur la fenêtre glissante). Vérifier `GET /api/interviews/{id}/access/events` pour distinguer une erreur de saisie répétée d'une saturation par IP partagée (`20` échecs / `15 minutes`, souvent due à un proxy non déclaré dans `TRUSTED_PROXIES`). Après expiration de la fenêtre ou réinitialisation du mot de passe, un déverrouillage réussi réinitialise le compteur `(tokenHash, clientIp)`.
- **Déconnexion soudaine d'un collaborateur en cours de préparation (`401`)** : vérifier si le TTL glissant de 30 minutes d'inactivité ou le TTL absolu de 2 heures est dépassé, ou si une action Lead (`ACCESS_REVOKED`, `ACCESS_REGENERATED`, `PASSWORD_RESET`) apparaît dans `GET /api/interviews/{id}/access/events`. Le collaborateur doit relancer `POST /api/interview-access/{accessToken}/unlock`.
- **Erreurs `401` sur `GET /api/collaborator/interview` malgré un jeton `Bearer` valide** : vérifier que le client ou un reverse proxy n'ajoute pas simultanément un en-tête `X-Auth-*`, ce que `CollaboratorAccessSessionAuthenticator` rejette systématiquement en `401`.
- **Retour arrière sur une révocation involontaire** : un accès `REVOKED` ne peut pas être réactivé avec son ancien lien. Exécuter `POST /api/interviews/{id}/access/regenerate` pour émettre un nouveau lien actif.
