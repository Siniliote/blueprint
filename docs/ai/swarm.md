# Retours d'expérience `/swarm`

Ce document consigne les retours d'expérience des sessions multi-agents `/swarm` menées sur ce dépôt afin d'identifier les points de friction et d'améliorer le fonctionnement d'une session à l'autre.

Les règles opérationnelles issues de ces retours ne sont pas dupliquées ici : elles sont maintenues dans `AGENTS.md` (section `Mode /swarm`) et dans `.agents/skills/symfony-orchestrator/references/workflow.md`.

---

## 1. Retour d'expérience #1 : implémentation du listing paginé `User`

### Architecture de l'essaim lancé

| Bee | Rôle | Périmètre de fichiers | Mode d'action |
| :--- | :--- | :--- | :--- |
| `security-setup` | Installation et configuration de `symfony/security-bundle` | `composer.*`, `config/packages/security.yaml`, `src/Shared/*/Security/*` | Parallèle avec `shared-core` |
| `shared-core` | Socle générique (pagination, DataLoader, `FluentQueryBuilder`) | `src/Shared/Domain/Pagination/*`, `src/Shared/Application/*`, `FluentQueryBuilder.php`, tests associés | Parallèle avec `security-setup` |
| `user-listing` | Tranche verticale `SearchUser` (9 composants et tests) | `src/User/**/*` et `tests/*/User/**/*` (nouveaux fichiers) | Démarre après publication des contrats `#6` et `#7` |
| `verifier` | Audit des 10 invariants et QA globale | Lecture seule (aucune édition) | Démarre après `[done]` de `user-listing` (`#8`) |
| `monitor` | Surveillance anti-blocage | Lecture du board uniquement | Actif en arrière-plan jusqu'au `[done]` final |

### Déroulement observé

1. Clarification préalable (2 questions : choix de l'agrégat `User` et de ses filtres/tris, autorisation d'ajouter `symfony/security-bundle`).
2. Exécution parallèle de `security-setup` et `shared-core`, chacun publiant ses signatures exactes et ses résultats de tests sur le board (`#6`, `#7`).
3. Implémentation de la tranche verticale `SearchUser` par `user-listing` à partir de ces contrats (`#8`).
4. Audit complet par `verifier` (`#9`) : `castor qa:fast --no-fix` vert du premier coup (124 tests PHPUnit, 0 erreur PHPStan level max + strict + dead-code, 0 violation PHPArkitect sur 118 classes, 0 fichier à corriger sur PHP-CS-Fixer).

### Points de friction identifiés

1. **Branche et worktree Git** : les workers ont été lancés en `workspace: "inherit"` pour partager `vendor/` et la pile Docker. Le travail a donc été effectué sur `main` avant d'être basculé sur une branche dédiée.
2. **Skills projet non invoqués explicitement** : le dépôt dispose déjà de skills spécialisés (`.agents/skills/symfony-*`), mais les briefs ne les ont pas référencés explicitement.
3. **Ambiguïtés dans le prompt initial** : l'entité cible (`<Entité>`) et la compatibilité entre « ne pas modifier la stack » et « sécurité déclarative » (alors que `symfony/security-bundle` n'était pas installé) ont nécessité une étape de clarification.

### Actions d'amélioration reportées

- Imposer la création d'un worktree via `castor wt:create <branch>` avant toute écriture et la validation humaine préalable pour tout `composer require` (reporté dans `AGENTS.md` et `workflow.md`).
- Référencer explicitement les skills `.agents/skills/symfony-*` dans le brief de chaque Bee et documenter les sous-namespaces par couche dans `AGENTS.md`.

---

## 2. Retour d'expérience #2 : autorisation hybride RBAC et ReBAC (ADR-0007)

### Architecture de l'essaim lancé (par vagues)

| Vague | Bee | Rôle | Périmètre de fichiers |
| :--- | :--- | :--- | :--- |
| 1 | `shared-security` | Création du worktree et noyau `Shared/Security` (étapes 1 et 2) | `src/Shared/*/Security/*`, `DomainExceptionResolver`, `Kernel`, `config/services.yaml` |
| 2 | `core-tests` | Tests unitaires et d'intégration du noyau (étape 3) | `tests/{Unit,Integration}/Shared/**/*` |
| 2 | `user-authz` | Implémentation de référence `User` et parité mémoire / SQL (étape 4) | `src/User/**/*`, `tests/**/User/**/*` |
| 2 | `docs` | Documentation Docs-as-Code et statut ADR (étape 5) | `docs/architecture.md`, `docs/domain/user.md`, `docs/adr/0007-*.md`, `CONTEXT.md` |
| 3 | `verifier` | Audit des 9 invariants et QA complète (`qa:fast` puis `qa`) | Lecture seule (aucune édition) |
| Continu | `monitor` | Surveillance anti-blocage | Lecture du board uniquement |

### Progrès observés par rapport au retour #1

1. **Isolation Git et Docker dès le départ** : `shared-security` a créé le worktree `feat/hybrid-authorization-rbac-rebac` via `castor wt:create` avant toute écriture ; l'arbre principal `main` est resté intact.
2. **Couplage explicite aux skills projet** : chaque Bee a chargé son skill dédié (`symfony-developer`, `symfony-tests`, `symfony-docs`, `symfony-reviewer`, `symfony-qa`), produisant 0 violation PHPArkitect (145 classes), 0 erreur PHPStan max, 0 fichier PHP-CS-Fixer et `castor docs:check` vert dès le premier passage.
3. **Démarrage sans clarification préalable** : l'ADR-0007 fournissait le contrat complet et `symfony/security-bundle` était déjà installé.
4. **Lancement par vagues et autonomie pair-à-pair** : les workers de la vague 2 n'ont été créés qu'après publication des signatures `#3`. Le `verifier` a traité directement un écart de diff avec `@shared-security` (`#11` -> `#12` -> `#13`) sans réveiller le coordinateur. Durée totale de bout en bout (incluant `castor qa` complet avec Xdebug, Pact et Infection à 95,91 % MSI sur 204 tests) : environ 13 minutes.

### Nouveaux points de friction identifiés

1. **Effet de bord de `castor wt:create` sur `.agents/skills/mate-*/SKILL.md`** : l'initialisation du worktree a réécrit 7 fichiers suivis en anglais avec des droits `root` depuis le conteneur. Le `verifier` l'a détecté et fait restaurer, mais ce bruit se reproduit à chaque création de worktree.
2. **Angle mort du `verifier` sur des défauts d'intégration subtils** : malgré `castor qa` vert et 9/9 invariants conformes, une revue `/code-review` complémentaire a relevé 3 défauts mineurs :
   - un double tag `app.permission_strategy` sur `RbacPermissionStrategy` (détectable uniquement via `castor sf debug:container --tag=...`) ;
   - l'ignorance silencieuse au build d'un `PermissionNodeProviderInterface` exigeant des arguments de constructeur dans `PermissionNodeUniquenessPass` ;
   - un en-tête `X-Auth-Email-Domain` présent mais vide ou contenant uniquement `@` qui retombait sur « sans restriction » au lieu de *fail-closed*.
3. **Course potentielle entre `docs` et `user-authz`** : `docs` a terminé avant `user-authz` en s'appuyant sur les noms de classes prévus par l'ADR-0007. Sans ADR figé classe par classe, `docs` risque de diverger du code final.
4. **Point de convergence `config/services.yaml`** : `shared-security` (vague 1) puis `user-authz` (vague 2) ont tous deux modifié `config/services.yaml`. Le séquencement en vagues a évité toute collision, mais deux Bounded Contexts développés en parallèle se heurteraient sur ce fichier.

### Actions d'amélioration reportées

- **Fiabiliser `castor wt:create`** : empêcher `mate discover` de modifier les fichiers suivis `.agents/skills/mate-*/SKILL.md` (corrigé sur `fix/mate-skills-and-worktree-init`).
- **Enrichir le brief du `verifier`** : ajouter l'inspection `castor sf debug:container --tag=<tag>` pour tout nouveau tag ou `_instanceof`, et la vérification *fail-closed* des entrées présentes mais mal formées (reporté dans `AGENTS.md` et `workflow.md`).
- **Séquencer `docs` après les workers d'implémentation** lorsque les noms exacts de classes et routes ne sont pas déjà figés dans un ADR (reporté dans `AGENTS.md` et `workflow.md`).
- **Remplacer les exclusions manuelles dans `config/services.yaml`** par des globs par sous-namespace afin que plusieurs Bounded Contexts puissent évoluer en parallèle sans collision.

---

## 3. Retour d'expérience #3 : Bounded Context `QuestionCatalog` (issue #4, F1)

### Architecture de l'essaim lancé (par vagues)

| Vague | Bee | Rôle | Périmètre de fichiers |
| :--- | :--- | :--- | :--- |
| 0 | Coordinateur | Lecture issue/plan, contrôle absence de blocage, démarrage stack worktree | Aucune écriture |
| 1 | `domain-app` | Couches `Domain/` et `Application/` (76 fichiers) et publication du contrat (`#3`, `#5`) | `src/QuestionCatalog/{Domain,Application}/**/*` |
| 2 | `infra-persistence` | Couche `Infrastructure/`, mapping Doctrine, migration PostgreSQL, `phparkitect.php` | `src/QuestionCatalog/Infrastructure/**/*`, `config/packages/doctrine.yaml`, `src/Migrations/*`, `phparkitect.php` |
| 2 | `http-api` | Contrôleurs HTTP, payloads validés, OpenAPI, `#[RequirePermission]` | `src/QuestionCatalog/UserInterface/Http/**/*` |
| 3 | `tests` | Tests unitaires, intégration (parité mémoire/SQL, Messenger) et fonctionnels (20 fichiers) | `tests/{Unit,Integration,Functional}/QuestionCatalog/**/*` |
| 3 | `docs` | Docs-as-Code, ADR-0008, `CONTEXT.md`, `mkdocs.yml` puis rapport HTML en vague 6 | `docs/domain/question-catalog.md`, `docs/adr/0008-*.md`, `CONTEXT.md`, `mkdocs.yml`, `build/reports/issue-4-report.html` |
| 4 | `verifier` | Audit des 9 invariants, tags DI, fail-closed, `castor qa:fast --no-fix` puis `castor qa` | Lecture seule (aucune édition) |
| 5 | `code-reviewer` | Passe complète `code-review` sur l'ensemble du diff et vérification des correctifs | Lecture seule (aucune édition) |
| Continu | `monitor` | Surveillance anti-blocage | Lecture du board uniquement |

Durée totale de bout en bout : environ 45 minutes (35 messages sur le board, 135 fichiers créés ou modifiés, +8 831 / -4 lignes, 351 tests PHPUnit / 2 683 assertions, 100 % de couverture statements et méthodes sur `src/QuestionCatalog/`, Infection à 97,29 % MSI global avec 0 mutant échappé sur `QuestionCatalog`, 9/9 outils `castor qa` validés et draft PR #12 ouverte).

### Progrès observés par rapport au retour #2

1. **Zéro modification de `config/services.yaml`** : les globs par sous-namespace et `_instanceof` ont absorbé un Bounded Context complet (107 fichiers source) sans aucune édition de `config/services.yaml` ni doublon de tag DI.
2. **Zéro bruit sur `.agents/skills/mate-*/SKILL.md`** : le correctif issu du retour #2 a totalement éliminé les fichiers parasites dans le worktree.
3. **Séquencement par vagues sans collision** : la publication exhaustive des signatures par `domain-app` (`#3`) a permis le parallélisme de la vague 2 puis de la vague 3 avec zéro conflit de fichier et un alignement exact de la documentation sur les 13 routes et 9 codes RFC 9457.
4. **Complémentarité du binôme `verifier` et `code-reviewer`** : alors que `castor qa:fast` et les 9 invariants étaient tous verts en vague 4, la passe `code-review` en lecture seule a détecté 3 défauts majeurs subtils :
   - expansion Unicode de `ThemeName::normalized()` (`İ` doublant de longueur en minuscules, dépassant `VARCHAR(120)` et exposant `/normalizedName` en `422`) ;
   - absence de `ResetInterface` sur `DbalQuestionThemeSummaryDataLoader` (service singleton stateful en mode worker FrankenPHP) ;
   - branches mortes `toBool()` sous `pdo_pgsql` et angles morts `MBString` / fuseaux horaires exposés aux mutations Infection.
5. **Contrôle coordinateur entre vagues 1 et 2** : une vérification rapide de `QuestionSearchCriteria` avant la vague 2 a identifié l'absence du champ `leadAccess` nécessaire à la parité mémoire/SQL, corrigé en une minute avant tout code Infrastructure.

### Nouveaux points de friction identifiés

1. **Multi-`@mentions` dans un seul message du board (`#24` et `#30`)** : un message du coordinateur adressant simultanément `@code-reviewer` et `@verifier` a réveillé `code-reviewer` tandis que `verifier` est resté en état `waiting` après lecture, nécessitant un post séparé dédié à `@verifier`.
2. **Oubli de la mention `@coordinator` dans le brief initial (`#1`)** : le premier brief ne précisait pas explicitement de mentionner `@coordinator` en fin de tâche (le worker l'a fait spontanément, mais un worker peut sinon terminer sans réveiller le coordinateur).
3. **Limites d'outillage révélées par le premier Bounded Context métier complet** :
   - la règle 5 de `phparkitect.php` (`IsReadonly` sur `Domain\ValueObject`) n'excluait pas les enums PHP 8.5 (`IsNotEnum`) ;
   - `Infection` exécuté sous `memory_limit=128M` (défaut CLI PHP) a échoué en OOM lors du nettoyage temporaire à 1 476 mutants, imposant un relèvement à `512M` dans `.castor/qa.php` et `.github/workflows/ci.yaml` puis une seconde exécution complète de `castor qa`.
4. **Troncature des messages longs du board** : les messages très détaillés (`#3` contrat de 76 fichiers, `#17` rapport de revue complet) ont dépassé la limite d'affichage direct de `read_board` et nécessité une lecture du fichier de sortie.

### Actions d'amélioration reportées

- **Une seule `@mention` d'action par message sur le board** : envoyer un `post_message` dédié par worker (en parallèle dans le même tour si besoin) au lieu de regrouper deux consignes dans un même post (reporté dans `AGENTS.md` et `workflow.md`).
- **Mention `@coordinator [done]` explicite dans chaque brief** : exiger dans les critères de fin de chaque worker de poster `@coordinator [done]` afin de garantir le réveil du coordinateur (reporté dans `AGENTS.md` et `workflow.md`).
- **Binôme `verifier` + `code-reviewer` pour les fonctionnalités multi-couches** : systématiser la passe `code-review` en lecture seule avec contrôles ciblés sur l'Unicode/longueurs DB, les services stateful (`ResetInterface` FrankenPHP) et les mutants Infection (`MBString`, UTC, branches mortes) (reporté dans `AGENTS.md` et `workflow.md`).
- **Contrôle des contrats inter-vagues par le coordinateur** : vérifier rapidement les ports critiques publiés en fin de vague 1 (notamment les critères de sécurité SQL) avant de déclencher la vague 2 (reporté dans `AGENTS.md` et `workflow.md`).

---

## 4. Retour d'expérience #4 : Bounded Context `Interview` et accès protégé par lien / QR code (issue #5, F2)

### Architecture de l'essaim lancé (par tranches empilées et vagues)

La livraison a été découpée en 3 branches empilées dans un seul worktree Docker (`feat/5-1-interview-core-and-freezing`, `feat/5-2-interview-access-link-qrcode`, `feat/5-3-collaborator-unlock-and-docs`), en réutilisant les mêmes workers d'une tranche à l'autre :

| Vague / Rôle | Bee | Responsabilité | Périmètre de fichiers |
| :--- | :--- | :--- | :--- |
| 0 | Coordinateur | Lecture issue/plan, création du worktree, installation des 3 dépendances Composer validées, bascule entre branches empilées, PRs et artifact HTML | `composer.json`, `composer.lock`, `symfony.lock`, `config/packages/lock.yaml`, `build/reports/issue-5-report.html` |
| 1a, 3a | `shared-bridge` | Promotion `ActorRole*`, contrat Published Language F1/F2, sécurité `Shared` (`CollaboratorAccessScope`, anti-bruteforce, temps constant, RFC 9457 `429` + `Retry-After`) | `src/Shared/**/*`, `src/QuestionCatalog/**/*`, `config/services.yaml`, `config/packages/{nelmio_api_doc,rate_limiter}.yaml` |
| 1b, 2a, 3b | `interview-domain-app` | Couches `Domain/` et `Application/` sur les 3 tranches (`Collaborator`, `Interview`, `InterviewAccess`, `InterviewAccessSession`, sécurité Lead et Collaborateur) | `src/Interview/{Domain,Application}/**/*` |
| 1c, 2b, 3c | `interview-infra` | Persistance Doctrine, types DBAL 4, `SvgQrCodeGenerator`, `DbalInterviewAccessEventRecorder` hors transaction, `DbalCollaboratorInterviewFinder` étanche, `CollaboratorAccessSessionAuthenticator`, 3 migrations, fixtures | `src/Interview/Infrastructure/**/*`, `config/packages/{doctrine,security}.yaml`, `src/DataFixtures/*`, `src/Migrations/*` |
| 1c, 2b, 3c | `interview-http` | 6 contrôleurs HTTP Lead et Collaborateur (15 endpoints) et 10 payloads JSON validés | `src/Interview/UserInterface/Http/**/*` |
| 1d, 2c, 3d | `tests` | 187 nouveaux tests unitaires, d'intégration et fonctionnels (figeage, unicité, parité mémoire/SQL, QR code SVG, anti-bruteforce `429`, temps constant, étanchéité, révocation, TTL) | `tests/{Unit,Integration,Functional}/{Shared,QuestionCatalog,Interview}/**/*` |
| 3d | `docs` | Documentation `docs/domain/interview.md`, ADR-0009, runbook `docs/ops/interview-access-and-bruteforce.md`, mises à jour `shared.md`, `question-catalog.md`, `CONTEXT.md`, `mkdocs.yml` | `docs/**/*`, `CONTEXT.md`, `mkdocs.yml` |
| 1e, 2d, 3e | `verifier` | Audit des invariants par tranche (`castor qa:fast --no-fix`) puis suite CI complète `castor qa` en fin de tranche 3 | Lecture seule (aucune édition) |
| 3e | `code-reviewer` | Passe `code-review` complète sur le diff cumulé `main..HEAD` et revue de suivi après correctifs | Lecture seule (aucune édition) |

Volume et qualité mesurés en fin de session : 66 messages sur le board, 39 commits atomiques sans squash répartis en 3 draft PRs empilées (#18, #19, #20), 275 fichiers (+19 187 / -162 lignes), 549 tests PHPUnit / 5 251 assertions (94,57 % de lignes couvertes), Infection à 97,41 % MSI (2 374 tués / 2 437 total, 100 % mutation coverage, 0 non couvert), 9/9 outils `castor qa` verts en 253,26 s, et rapport HTML autonome publié en artifact `embedded_html` sur l'issue #5.

L'analyse détaillée de la consommation de tokens de cette session (671 appels LLM, 107,76 M de `cache_read_tokens`, 7,96 M d'`input_tokens` dont 62,1 % liés à 21 pics d'invalidation de cache, 728 k `output_tokens`, répartition par agent/phase/outil et pistes d'optimisation chiffrées) est documentée dans [docs/ai/swarm-tokens-issue-5.md](swarm-tokens-issue-5.md).

### Progrès observés par rapport au retour #3

1. **PRs empilées dans un worktree unique** : le travail par tranches dans un même worktree Docker a permis de valider chaque tranche de manière indépendante (`verifier` + `castor qa:fast --no-fix`) avant d'ouvrir la branche suivante, sans recréer de stack Docker ni de nouveaux workers.
2. **Respect d'une `@mention` par post et collaboration pair-à-pair** : aucun worker n'est resté bloqué en attente. Pendant la phase de correctifs, `interview-infra` a sollicité directement `@shared-bridge` (`#58` -> `#59` -> `#60`) pour ajouter `$parameterTypes` à `FluentQueryBuilder::where()`, sans détour par le coordinateur.
3. **Arbitrage précoce des contraintes PHPArkitect et PHPStan** : avant d'écrire `Interview::$entries`, `interview-domain-app` a signalé (`#4`) l'incompatibilité entre la règle 1 de `phparkitect.php` (interdisant `Doctrine\Common\Collections` dans `Domain`) et `phpstan-doctrine` sur `#[ORM\OneToMany]`. Le choix d'un `#[ORM\ManyToOne]` unidirectionnel sur `InterviewQuestionEntry` a préservé `phparkitect.php` sans contournement.
4. **Complémentarité confirmée du binôme `verifier` et `code-reviewer`** :
   - `verifier` a bloqué les tranches 2 (`#26`) et 3 (`#49`) pour imposer `#[\SensitiveParameter]` et `__debugInfo()` sur les 14 classes manipulant des secrets en clair ;
   - `code-reviewer` (`#50`) a détecté 3 défauts majeurs invisibles aux outils statiques (mutation d'une entité ORM gérée dans `CollaboratorAccessSessionAuthenticator::authenticate()`, paramètres temporels DQL non typés en `Types::DATETIMETZ_IMMUTABLE`, masquage incomplet de `GeneratedQrCode` et des DTOs) ainsi que des branches mortes exposées à Infection, permettant un premier run `castor qa` vert à 97,41 % MSI.
5. **Gestion des valeurs par défaut sans édition de `.env`** : la variable `COLLABORATOR_ACCESS_BASE_URL` a été pourvue d'une valeur par défaut via `config/services.yaml` (`%env(default:...)%`), sans lire ni éditer `.env`.

### Nouveaux points de friction identifiés

1. **Épuisement de quota et redémarrage en cours de session longue** : l'enchaînement des 3 tranches (66 messages) a atteint la limite de quota à la transition Vague 3b -> 3c. La bascule vers un modèle tiers a échoué sur une limite tierce, imposant une pause et un redémarrage qui a arrêté les workers et vidé la base PostgreSQL `tmpfs`. Comme la Vague 3b avait ajouté de nouvelles interfaces non encore implémentées par la Vague 3c, le conteneur `php` redémarrait en boucle jusqu'à l'écriture des adaptateurs Infrastructure.
2. **Fichier parasite `CLAUDE.md` généré par `composer require`** : le plugin Composer `symfony/ai-mate` recrée un fichier non suivi `CLAUDE.md` lors de chaque `composer require`, imposant sa suppression manuelle avant commit.
3. **Droits du répertoire `.worktrees/`** : le dossier vide `.worktrees/` appartenait à `nobody:nogroup`, bloquant le premier `castor wt:create` jusqu'à sa suppression et recréation avec l'utilisateur courant.
4. **Rejets de validation sur certaines commandes CLI des workers** : une commande chaînant `rm -f` et `git commit` (`#18`) ainsi que l'appel `castor sf debug:container --tag=...` par `verifier` (`#16`, `#49`) ont été refusés par la validation de commandes, nécessitant une reprise par le coordinateur ou `code-reviewer`.

### Actions d'amélioration reportées

- **Séparer strictement nettoyage de fichiers et commits Git** : ne jamais chaîner `rm` et `git commit` dans une même commande shell d'un worker.
- **Vérifier `git status --short` après chaque `composer require`** : supprimer tout fichier non suivi généré par `ai-mate` (`CLAUDE.md`) avant de commiter `composer.json` et `composer.lock`.
- **Ordonnancement de reprise après redémarrage Docker en milieu de vague** : lorsque des interfaces `Domain`/`Application` existent sans implémentation `Infrastructure`, livrer d'abord les fichiers `Infrastructure` avant de relancer `castor up` et de recréer/migrer les bases `dev` et `test` sur `tmpfs`.
- **Étendre la checklist `verifier` aux secrets en mémoire** : contrôler systématiquement `#[\SensitiveParameter]`, `__debugInfo()` masqué et `Cache-Control: no-store` dès qu'une fonctionnalité manipule des jetons, URLs secrètes ou mots de passe en clair.
- **Optimisation de la consommation de tokens (issues du bilan [`docs/ai/swarm-tokens-issue-5.md`](swarm-tokens-issue-5.md))** :
  - renouveler les workers par tranche empilée (`kill` entre tranches) pour éviter la croissance quadratique des `cache_read_tokens` (reporté dans `AGENTS.md`, `workflow.md` et `blueprint-issue-dev`) ;
  - bloquer mécaniquement `swarm(action="model", name="all")` et surveiller le budget de contexte via `.agents/hooks.json` ;
  - filtrer les commentaires GitHub (`--jq`), supprimer la duplication dans le commentaire de plan (`blueprint-issue-plan`), produire `build/qa/summary.json` dans `.castor/qa.php` et imposer un format structuré compact sur le board `/swarm` ;
  - instrumenter le benchmark Avant / Après sur le même modèle via `castor agent:metrics` (protocole dans [`docs/ai/benchmarks/README.md`](benchmarks/README.md)).

### Pistes d'amélioration ultérieures (hors périmètre immédiat)

Ces pistes restent volontairement en réserve tant que le premier benchmark normalisé sur le même modèle n'a pas mesuré le gain des optimisations ci-dessus :

- **Hook `PreToolUse` de réécriture sur `run_command`** : utiliser le champ `overwrite` des Lifecycle Hooks Antigravity (`.agents/hooks.json`) pour réécrire automatiquement certaines commandes shell verbeuses (ajout de `--no-progress`, filtrage `jq` sur les retours JSON volumineux ou troncature de logs réussis). Non activé immédiatement afin de conserver des hooks sans effet de bord sur les commandes exécutées et d'évaluer d'abord les filtres explicites dans Castor et les skills.
- **Routage de modèles par rôle** : affecter un modèle plus léger à des rôles ciblés (`docs`, `verifier`) uniquement après avoir établi une mesure comparative propre à modèle constant.

---

## 5. Retour d'expérience #5 : optimisation de la boucle QA pour les agents IA (issue #30)

À la suite de l'analyse de la session de l'issue #5 dans [`docs/ai/swarm-tokens-issue-5.md`](swarm-tokens-issue-5.md) (poste P4 : environ 204 500 tokens d'entrée générés par les sorties `run_command`), l'issue #30 a réorganisé l'outillage Castor et la répartition des vérifications QA entre agents, tout en constituant le premier essai en conditions réelles des garde-fous et de l'instrumentation introduits par la PR #29 (`feat/swarm-token-optimization`).

### Architecture de l'essaim lancé (par vagues)

| Vague | Bee | Rôle | Périmètre de fichiers |
| :--- | :--- | :--- | :--- |
| 0 | Coordinateur | Garde-fous GitHub, synchronisation `main`, création worktree, mesure de référence, draft PR #31, rapport HTML et clôture `In review` | Aucune édition de code suivi (`build/reports/issue-30-report.html`) |
| 1 | `castor-qa` | Mode `quiet-on-pass` + `fail-fast` sur `castor qa:fast --compact` et nouvelle tâche `castor qa:changed` | `.castor/qa.php` |
| 2 | `skills-rules` | Séparation stricte des usages QA par rôle dans les consignes et skills | `AGENTS.md`, `.agents/skills/symfony-orchestrator/references/workflow.md`, `.agents/skills/symfony-{developer,tests,qa}/SKILL.md` |
| 2 | `docs` | Documentation Docs-as-Code des boucles QA et du retour d'expérience | `docs/guides/qa-report.md`, `docs/ai/swarm.md` |
| 3 | `verifier` | Audit des 10 invariants, mesure avant/après (`qa:fast --no-fix --compact`), puis exécution unique de `castor qa` après revue | Lecture seule (aucune édition) |
| 4 | `code-reviewer` | Passe complète `code-review` sur `main..HEAD` en parallèle de la Vague 3, puis contre-revue après correctifs | Lecture seule (aucune édition) |

Volume et métriques mesurés (`castor agent:metrics` sur la session, modèle `gemini-4-neon-high`) : durée d'exécution `/blueprint-issue-dev` d'environ 25 minutes, 18 messages sur le board, 6 commits atomiques sans squash, 8 fichiers modifiés (`+888 / -103` lignes), 160 appels LLM cumulés sur 6 agents, contexte moyen par appel de 93 329 tokens (contre 160 594 sur l'issue #5, soit -41,9 %), taux de hit cache global de 91,8 %, 9/9 outils `castor qa` verts en 224,95 s (549 tests / 5 251 assertions, 94,57 % couverture lignes, Infection 97,41 % MSI / 0 mutant non couvert), et draft PR #31 ouverte.

### Séparation des usages QA par rôle et réduction de verbosité

Les règles opérationnelles complètes sont maintenues dans `AGENTS.md` et dans `.agents/skills/symfony-orchestrator/references/workflow.md`. La séparation retenue distingue deux niveaux de responsabilité :

- **Workers d'écriture** : exécutent des vérifications ciblées regroupées par lot cohérent avant chaque commit atomique avec `castor qa:changed` et `castor test -- --no-progress --colors=never <dossier>` (ou `--filter=...`), au lieu de relancer `castor qa:fast` sur l'ensemble du projet après chaque modification.
- **`verifier`** : porte les vérifications globales de tranche et de fin de livraison avec `castor qa:fast --no-fix --compact` en validation rapide et `castor qa` avant merge.

Les tâches `castor qa:changed` et `castor qa:fast --compact` (documentées dans [`docs/guides/qa-report.md`](../guides/qa-report.md)) appliquent un mode silencieux sur succès (`quiet-on-pass`) et un arrêt au premier échec (`fail-fast`), sans séquences ANSI ni barres de progression. Sur une exécution réussie de `castor qa:fast --no-fix --compact`, la sortie mesurée passe de 94 lignes (2 559 octets bruts, 2 547 octets sans ANSI) à 1 ligne (112 octets, 0 octet ANSI), soit une baisse de 98,9 % en nombre de lignes et de 95,6 % en octets.

### Progrès observés par rapport au retour #4

1. **Zéro pic d'invalidation de cache dans les 5 workers** : aucun worker n'a dépassé le seuil de 30 000 tokens d'entrée frais en un appel (`0` pic `cache_miss` sur `worker-1` à `worker-5`, contexte moyen entre 42 894 et 79 068 tokens, contexte maximal d'un worker à 118 894 tokens contre 417 646 sur l'issue #5).
2. **Parallélisation des lectures seules `verifier` et `code-reviewer` avant `castor qa` complet** : lancer la passe `code-review` en même temps que la vérification des 10 invariants et de `qa:fast --no-fix --compact` a permis de corriger les 6 constats mineurs en un cycle, puis de n'exécuter la suite lourde `castor qa` (225 s) qu'une seule fois sur le code final.
3. **Validation du hook de budget de contexte (`.agents/hooks.json`)** : le hook `warn_context_budget.py` s'est déclenché automatiquement au franchissement du seuil de 150 000 tokens dans le coordinateur (151 333 tokens).
4. **Détection de cas limites d'outillage par `code-reviewer`** : la revue a identifié 6 défauts subtils invisibles aux linters (compteur PHP-CS-Fixer après `--path-mode=intersection` lorsque `.castor/` est exclu par défaut par Symfony Finder, ancrage des expressions régulières PHPUnit sur `OK, but there were issues!`, résolution de `--base` en SHA via `--end-of-options`, retours chariot nus `\r`, accord singulier/pluriel et factorisation Docker docs).
5. **Réveil fiable et zéro collision de fichiers** : le découpage en vagues (code Castor en Vague 1, puis skills et docs en parallèle en Vague 2 sur les contrats exacts) et l'envoi d'une `@mention` dédiée par message ont éliminé tout blocage de worker et tout conflit Git.

### Nouveaux points de friction identifiés

1. **Copie d'un répertoire `vendor/` obsolète par `castor wt:create`** : `copy_worktree_vendor_if_matching()` dans `.castor/utils.php` compare uniquement le hash SHA-256 de `composer.lock` entre le worktree principal et le nouveau worktree. Après un `git merge --ff-only origin/main` sur le worktree principal sans `composer install` local, `composer.lock` était identique mais `vendor/` principal ne contenait pas `symfony/lock`, faisant redémarrer en boucle le conteneur PHP du nouveau worktree jusqu'à suppression de `vendor/` et réinstallation dans le conteneur.
2. **Recréation de `CLAUDE.md` lors d'un `composer install` à froid** : le plugin `symfony/ai-mate` recrée le fichier non suivi `CLAUDE.md` non seulement lors d'un `composer require` (constaté au retour #4), mais aussi lors d'une réinstallation complète de `vendor/` par `docker-entrypoint.sh`.
3. **Fichier non suivi `.castor.stub.php` dans les worktrees** : la génération de `.castor.stub.php` à la racine du worktree a imposé son exclusion explicite dans `collect_changed_php_files()` et l'interdiction de `git add -A` dans les briefs workers.
4. **Cumul de contexte dans le coordinateur sur une conversation réutilisée** : enchaîner `/blueprint-issue-plan 30`, la configuration des dépendances `blockedBy` de l'issue #23 et `/blueprint-issue-dev 30` dans la même conversation a concentré 3 pics d'invalidation de cache et 53 % des `cache_read_tokens` totaux dans le coordinateur (contexte maximal à 194 011 tokens). De plus, la comparaison des KPI normalisés pour 100 LOC entre une PR d'outillage de 888 lignes et un Bounded Context de 19 187 lignes reste non comparable directement à cause du coût fixe d'orchestration.

### Actions d'amélioration à reporter

- **Fiabiliser `copy_worktree_vendor_if_matching()` dans `.castor/utils.php`** : vérifier la cohérence entre `composer.lock` et `vendor/composer/installed.json` (par exemple via le `content-hash` ou la présence des paquets verrouillés) avant de copier `vendor/` depuis le worktree principal.
- **Isoler `/blueprint-issue-dev` dans une conversation dédiée (ou lancer `/compact` avant démarrage)** : éviter de démarrer un `/swarm` dans une conversation déjà chargée par `/blueprint-issue-plan` afin de maintenir le coordinateur sous le seuil de 150 000 tokens.
- **Systématiser la passe `code-review` avant l'unique `castor qa` final** : exécuter `verifier` (invariants + `castor qa:fast --no-fix --compact`) et `code-reviewer` en parallèle avant de lancer `castor qa` complet une seule fois sur le diff final validé.
- **Évaluer l'ajout de `.castor.stub.php` dans `.gitignore`** et conserver la suppression systématique de `CLAUDE.md` après toute réinstallation de `vendor/`.

---

## 6. Retour d'expérience #6 : regroupement des linters, parallélisation Castor et parallélisation CI (issue #25, QA-2)

Cette session met en œuvre le lot QA-2 (issue #25, rattachée à #23) dans la foulée des lots QA-1 (#24) et QA-4 (#30) déjà présents sur `main`. Elle confirme la stabilité des optimisations de contexte et de cache en conditions réelles, tout en mesurant les gains directs de la parallélisation Castor et CI.

### Architecture de l'essaim lancé (par vagues)

| Vague | Bee | Rôle | Périmètre de fichiers |
| :--- | :--- | :--- | :--- |
| 0 | Coordinateur | Garde-fous GitHub, création du worktree, mesures de référence avant modifications, contrôle inter-vagues, draft PR #33, rapport HTML et clôture `In review` | Aucune édition de code suivi (`build/reports/issue-25-report.html`) |
| 1 | `qa-scripts` | Script partagé de 5 linters (`bin/qa-lint.sh`), lanceur statique CI parallèle (`bin/qa-static-ci.sh`) et exclusion Docker prod | `bin/qa-lint.sh`, `bin/qa-static-ci.sh`, `.dockerignore` |
| 2 | `castor-qa` | Factorisation et parallélisation `Castor\parallel()` de `docs:check`, `qa:fast` (standard et `--compact`) et `qa` | `.castor/docs.php`, `.castor/qa.php` |
| 2 | `ci-workflow` | Extension ShellCheck et parallélisation Option CI-A dans le job `tests` | `.github/workflows/ci.yaml` |
| 3 | `docs` | Mise à jour Docs-as-Code et critères explicites de bascule vers l'Option CI-B | `docs/guides/qa-report.md`, `docs/architecture.md`, `AGENTS.md`, `README.md` |
| 4 | `verifier` | Audit des 10 invariants, `shellcheck`, mesures finales et suite `castor qa` complète | Lecture seule (aucune édition) |
| 5 | `code-reviewer` | Passe complète `code-review` sur `main..HEAD` en parallèle de la Vague 4, puis contre-revue des 3 commits de correction | Lecture seule (aucune édition) |

Volume et métriques mesurés (`castor agent:metrics` sur les 7 agents de la session, modèle `gemini-4-neon-high`) : durée d'exécution `/blueprint-issue-dev 25` d'environ 39 minutes, 22 messages sur le board, 8 commits atomiques sans squash, 10 fichiers modifiés (`+1 048 / -324` lignes), 191 appels LLM cumulés, entrée fraîche de 1 104 613 tokens (1 seul pic cache-miss de 68 492 tokens dans le coordinateur, soit 6,2 %), taux de hit cache global de 93,4 % (15 625 155 `cache_read_tokens`), contexte moyen par appel de 87 590 tokens (contre 93 329 sur l'issue #30 et 160 594 sur l'issue #5), 78 329 tokens d'entrée issus de `run_command`, 9/9 outils `castor qa` verts en 178,75 s (549 tests / 5 251 assertions, 94,57 % couverture lignes, Infection 97,41 % MSI / 0 mutant non couvert), draft PR #33 ouverte et rapport HTML publié en artifact `embedded_html` #1.

### Progrès observés par rapport au retour #5

1. **Stabilité du cache prompt et zéro pic dans les 6 workers** : le taux de hit cache progresse de 91,8 % (#30) à 93,4 % (#25) et le contexte moyen baisse à 87 590 tokens. Aucun des 6 workers n'a subi de pic d'invalidation de cache (`0` pic `> 30 k` sur `worker-1` à `worker-6`, contextes moyens entre 52 533 et 115 058 tokens).
2. **Application stricte des garde-fous de skills** : l'invocation initiale `/blueprint-issue-plan 25` a été refusée immédiatement sans lecture de code ni écriture GitHub car l'issue portait déjà le label `agent:ready`. Le lancement `/blueprint-issue-dev 25` qui a suivi a passé les 6 garde-fous sans intervention humaine.
3. **Contrôle de contrat inter-vagues efficace** : la vérification par le coordinateur du format `=== <label> (exit <code>) ===` et de la validation JSON `openapi:dump` publiés en fin de Vague 1 (`qa-scripts`) a permis de lancer `castor-qa` et `ci-workflow` en parallèle en Vague 2 avec zéro collision de fichier et zéro reprise d'interface.
4. **Haute valeur ajoutée de `code-reviewer` sur les cas limites** : alors que `verifier` validait les 10 invariants et `castor qa` à 9/9, `code-reviewer` a identifié 3 défauts importants et 1 point mineur invisibles aux essais nominaux :
   - labels inconnus ou dupliqués ignorés silencieusement dans `parse_qa_lint_output()`, pouvant produire un résumé contradictoire (`5/5 checks passed` sur une sortie invalide) ;
   - code mort (`run_qa_docs()`, paramètre `$allowFailure` inutilisé dans `warmup_dev_cache()`) et perte de la sortie d'erreur du warmup dans `all()` ;
   - absence de garde `mktemp -d || exit 1` sous `set -uo pipefail` (sans `-e`) et PIDs déjà récoltés laissés dans `task_pids` au `trap EXIT` ;
   - décalage d'UID (`root` contre `$(id -u):$(id -g)`) entre `Warmup dev cache` et `Static QA checks (parallel)` dans `.github/workflows/ci.yaml`.
5. **Gains mesurés directement sur les cibles QA-2** : sur caches chauds dans le worktree, `castor qa:fast --no-fix --no-test` passe de 9,05 s à 3,81 s (-57,9 %), `castor qa:fast --no-fix --compact` de 19,48 s à 14,47 s (-25,7 %) et `castor docs:check` de 3,55 s à 2,63 s (-25,9 %), tout en ajoutant le contrôle `openapi:dump` (5/5 linters) dans `bin/qa-lint.sh`.

### Points de friction identifiés

1. **Récidive de `copy_worktree_vendor_if_matching()` dans `castor wt:create`** : comme au retour #5 (correctif non encore implémenté sur `main`), le répertoire `vendor/` copié depuis l'arbre principal ne contenait pas `symfony/lock`, faisant échouer le démarrage du conteneur PHP du worktree sur `config/packages/lock.yaml`. La récupération (`castor down`, suppression de `vendor/` et `var/cache/`, `castor up`, création et migration de `app_test`) a allongé l'initialisation et recréé `CLAUDE.md` via `symfony/ai-mate`.
2. **Double exécution complète de `castor qa` (~3 minutes par passage)** : contrairement à l'action identifiée au retour #5, `verifier` a exécuté `castor qa` complet (170,69 s) dès la Vague 4 en parallèle de `code-reviewer`, avant de devoir le relancer une seconde fois (178,75 s) après les 3 commits de correction. Retarder `castor qa` complet jusqu'au verdict `APPROVE` de `code-reviewer` aurait économisé environ 3 minutes.
3. **Commits parallèles dans un même worktree et fichiers non suivis** : lors de la Vague 2 (2 workers) et de la passe de correction (3 workers en parallèle dans le même worktree `workspace: "inherit"`), la présence de `.castor.stub.php` et `CLAUDE.md` non suivis a imposé un staging strict fichier par fichier et une gestion prudente du verrou `.git/index.lock`.
4. **Absence de baseline CI distante exploitable sur `main`** : les derniers runs `ci.yaml` sur `main` avaient échoué avant l'exécution des étapes du job `tests`, limitant la comparaison CI avant ouverture de la PR à l'exécution conteneur locale de `bin/qa-static-ci.sh` (1 à 2 s sur caches chauds).
5. **Faux positif d'une regex de vérification sur le rapport HTML** : le motif `on[a-z]+\s*=` utilisé pour contrôler l'absence de gestionnaires JS inline a capturé l'attribut HTML standard `content=` de la balise `<meta>`, imposant un contrôle ancré par limite de mot (`\bon...`).

### Actions d'amélioration à reporter

- **Corriger en priorité `copy_worktree_vendor_if_matching()` dans `.castor/utils.php`** : problème reproduit deux sessions de suite (#30 et #25). Vérifier la cohérence de `vendor/composer/installed.json` avant copie afin d'éliminer les démarrages de worktree cassés.
- **Scinder explicitement le brief `verifier` en deux phases dans `workflow.md` et `blueprint-issue-dev`** : en Vague 4 (en parallèle de `code-reviewer`), exécuter uniquement les invariants et `castor qa:fast --no-fix --compact` ; n'exécuter `castor qa` complet qu'une seule fois après `APPROVE` de `code-reviewer`.
- **Éliminer le bruit des fichiers non suivis en worktree** : évaluer l'ajout de `.castor.stub.php` dans `.gitignore` et nettoyer `CLAUDE.md` lors de `castor wt:create` ou `docker-entrypoint.sh`.
- **Ancrer les expressions régulières de validation HTML dans `symfony-delivery-report`** : utiliser une limite de mot (`\bon[a-z]+\s*=`) pour éviter les faux positifs sur `content=` ou `action=`.

---

## 7. Retour d'expérience #7 : parallélisation de PHPUnit avec ParaTest (issue #26, QA-3)

Cette session met en œuvre le lot QA-3 (issue #26, rattachée à #23) sur le socle QA-1 (#24), QA-2 (#25) et QA-4 (#30) déjà présent sur `main`. Elle parallélise `Project Test Suite` via `brianium/paratest` (validé par décision humaine `1A`) en local, dans les worktrees et en CI, avec clonage PostgreSQL rapide via `TEMPLATE app_test`.

### Architecture de l'essaim lancé (par vagues)

| Vague | Bee | Rôle | Périmètre de fichiers |
| :--- | :--- | :--- | :--- |
| 0 | Coordinateur | Garde-fous GitHub, vérification du prérequis `2A`, création du worktree, mesures de référence avant modification, contrôle inter-vagues, diagnostic A/B Infection, draft PR #36, rapport HTML et clôture `In review` | Aucune édition de code suivi (`build/reports/issue-26-report.html`) |
| 1 | `composer-isolation` | Ajout de `brianium/paratest` (`^7.31`, `require-dev`) et isolation `cache` / `lock` par worker en `test` | `composer.json`, `composer.lock`, `config/packages/cache.yaml`, `config/packages/lock.yaml` |
| 1 | `db-provisioner` | Script partagé de création/migration unique, clonage `TEMPLATE app_test` (`pdo_pgsql`) et warmup `test` | `bin/prepare-test-databases.sh`, `bin/clone-test-databases.php` |
| 2 | `castor-worktree` | Intégration ParaTest dans `test()`, `qa:fast`, `qa` (PCOV parent + `--passthru-php`), durcissement JUnit et `wt:create` | `.castor/qa.php`, `.castor/worktree.php` |
| 2 | `ci-dependabot` | Parallélisation `Project Test Suite` et `shellcheck` en CI, groupe Dependabot `phpunit-paratest` | `.github/workflows/ci.yaml`, `.github/dependabot.yaml` |
| 3a | `tests` | Vérification de stabilité sur 3 exécutions consécutives, `--processes=2/4`, ciblage fichier unique / répertoire / `--filter` et Pact | Lecture et exécution uniquement (aucune édition nécessaire) |
| 3b | `docs` | Mise à jour Docs-as-Code (workflow ParaTest, clonage, mesures avant/après et règle de synchronisation PHPUnit/ParaTest) | `AGENTS.md`, `docs/guides/qa-report.md`, `docs/guides/worktrees.md`, `docs/ai/development-process.md`, `README.md` |
| 4 | `verifier` | Audit des 11 invariants numérotés, `castor qa:fast --no-fix --compact` et `castor qa` complet | Lecture seule (aucune édition) |
| 4 | `code-reviewer` | Passe complète `code-review` sur `main..HEAD` en parallèle de `verifier` | Lecture seule (aucune édition) |

Volume et métriques mesurés (`castor agent:metrics` sur les 9 agents de la session, modèle principal `gemini-4-neon-high`, avec délégation partielle sur `claude-sonnet-5-5-high` et bascule nominative de `code-reviewer` sur `gemini-4-neon-medium`) : durée d'exécution `/blueprint-issue-dev 26` d'environ 46 minutes, 20 messages sur le board, 7 commits atomiques sans squash, 15 fichiers modifiés (`+1 101 / -83` lignes, soit 14 fichiers `+945 / -82` hors `composer.lock`), 261 appels LLM cumulés, entrée fraîche de 1 438 286 tokens (3 pics cache-miss `> 30 k` représentant 347 061 tokens, soit 24,1 %), taux de hit cache global de 93,8 % (21 769 596 `cache_read_tokens`), 236 755 `output_tokens`, contexte moyen par appel de 88 919 tokens (contexte max coordinateur à 223 228 tokens), 9/9 outils `castor qa` verts en 188,91 s (549 tests / 5 251 assertions, 94,57 % couverture lignes, Infection 95,28 % MSI / 100 % mutation code coverage), draft PR #36 ouverte et rapport HTML publié en artifact `embedded_html` #1.

### Progrès observés par rapport au retour #6

1. **Taux de hit cache en progression et contexte moyen stable** : le taux de hit cache atteint 93,8 % (contre 93,4 % sur #25 et 91,8 % sur #30) avec un contexte moyen par appel maîtrisé à 88 919 tokens malgré 9 agents impliqués.
2. **Contrôle inter-vagues décisif et parallélisme sans collision** : la validation réelle de `bin/prepare-test-databases.sh`, des cas fail-closed et d'un premier lancement `vendor/bin/paratest` (3,22 s) avant la Vague 2 a permis à `castor-worktree` et `ci-dependabot` de travailler en parallèle sans aucune reprise d'interface ni collision de fichier.
3. **Vérification empirique du contrat PCOV sous ParaTest** : les workers de Vague 2 ont testé les options exactes de `ParaTest v7.31.0` dans le conteneur et établi que `-d pcov.enabled=1 -d pcov.directory=/app/src` doit être passé à la fois sur le processus parent et via `--passthru-php` aux workers enfants (sinon `MissingResultsException` ou bascule sur `XdebugDriver`).
4. **Diagnostic factuel d'un écart apparent de MSI Infection** : un test A/B ciblé sur `src/Interview` a démontré l'équivalence exacte entre les couvertures XML produites par ParaTest et PHPUnit (86 071 références identiques, 845/878 mutants tués en 50 s avec ParaTest contre 844/878 en 55 s avec PHPUnit). `code-reviewer` a confirmé la cause racine : sur `main`, aucune base `app_test1..N` n'était clonée, de sorte que les threads Infection injectant `TEST_TOKEN=1..nproc` échouaient sur `SQLSTATE[08006]` (faux tués gonflant le MSI à 97,41 %), alors que les threads 1 à 4 s'exécutent désormais sur de vraies bases isolées.
5. **Revue `code-reviewer` précise et contre-expertise technique d'un worker** : `code-reviewer` a détecté que `--processes` typé `?int` dans `qa:fast` et `qa` affichait l'aide en code retour `0` sur `--processes=abc` (corrigé en `?string` fail-closed dans `aafe051`), tandis que `db-provisioner` a prouvé via PHPStan `level: max` et un essai sur port `70000` que `parse_url()` sous PHP 8.5 rejette déjà nativement tout port supérieur à 65535, évitant d'ajouter du code mort ou un `@phpstan-ignore`.
6. **Gains mesurés sur la boucle QA locale** : `castor test` passe de 9,81 s à 5,55 s (-43 % mural, moteur de 9,00 s à 3,25–3,70 s), `castor qa:fast --no-fix --compact` de 25,11 s à 9,60–11,98 s (-52 % à -62 %), et l'étape `PHPUnit & Coverage` de `castor qa` de 21,11 s à 8,33 s (-60 %) à couverture constante (94,57 %).

### Points de friction identifiés

1. **Troisième récidive consécutive de `copy_worktree_vendor_if_matching()` dans `castor wt:create`** : comme aux retours #5 (#30) et #6 (#25), la copie de `vendor/` depuis `main` sans `symfony/lock` a empêché le démarrage du conteneur PHP du worktree, imposant une reconstruction manuelle de `vendor/` et recréant le fichier non suivi `CLAUDE.md`.
2. **Quatre exécutions complètes de `castor qa` (incluant la baseline)** : `castor qa` a tourné en baseline Vague 0 (152,87 s), après la Vague 2 pour fournir des mesures chiffrées à `docs` (271,58 s sous contention hôte), en Vague 4 via `verifier` (175,43 s) puis une quatrième fois après la correction mineure `aafe051` (188,91 s). Chaque exécution d'Infection durant environ 2 à 3 minutes, cette redondance a représenté près de la moitié de la durée totale de la session.
3. **Gestion de quotas multi-modèles et erreur 429 sur modèle tiers** : la baisse du quota principal (16 % en fin de Vague 2, puis 4 % en Vague 5) a conduit à lancer les workers des Vagues 3 et 4 sur des modèles tiers ; `code-reviewer` (`claude-opus-5-5-high`) a été arrêté sur `429 RESOURCE_EXHAUSTED`, nécessitant une bascule nominative vers `gemini-4-neon-medium` (sans jamais appeler `name="all"`).
4. **Dépassement du budget de contexte du coordinateur (223 228 tokens)** : l'enquête A/B sur la variation du MSI Infection a été menée directement par le coordinateur plutôt que déléguée à un worker dédié, déclenchant le hook `warn_context_budget.py` à 155 042 tokens et générant les 3 pics cache-miss de la session.
5. **Workers laissés en état `waiting` après la livraison** : les 8 workers n'ont pas été fermés (`swarm(action="kill")`) à la fin de la Vague 5, laissant croire dans l'interface Swarm que l'essaim attendait une action alors que la PR #36 et le rapport HTML étaient déjà publiés.
6. **Récidive du faux positif de la regex de vérification HTML** : déjà noté au retour #6, le motif non ancré `on[a-z]+=` a de nouveau rejeté un attribut HTML standard avant correction par `[[:space:]]on[a-z]+=`.

### Actions d'amélioration à reporter

- **Corriger en priorité `copy_worktree_vendor_if_matching()` dans `.castor/utils.php`** : problème reproduit sur 3 sessions consécutives (#30, #25, #26) ; vérifier la concordance entre `composer.lock` et `vendor/composer/installed.json` avant de copier `vendor/`.
- **Fermer les workers (`swarm(action="kill")`) en clôture de `/blueprint-issue-dev`** : une fois la draft PR ouverte, l'artifact HTML publié et le statut passé à `In review`, arrêter les workers en veille afin que l'interface Swarm reflète un état terminé sans ambiguïté.
- **Éviter les exécutions redondantes d'Infection dans une même session** : relever les mesures avant/après sur `castor test`, `castor qa:fast --no-fix --compact` et l'étape `PHPUnit & Coverage` isolée (`castor qa --no-infection --no-pact` si nécessaire), puis exécuter `castor qa` complet une seule fois après le verdict `APPROVED` de `code-reviewer`.
- **Déléguer les diagnostics techniques imprévus à un worker dédié** : ne pas absorber dans le coordinateur des séries de commandes d'investigation (comme le test A/B Infection) afin de rester sous le seuil de 150 000 tokens.
- **Aligner le parallélisme Infection sur les bases clonées** : ouvrir un ticket de suivi dédié pour borner `--threads` dans Infection ou cloner autant de bases `app_test1..N` que de threads lorsque `nproc > 4`.
- **Ancrer le contrôle de gestionnaires JS inline dans `symfony-delivery-report`** : utiliser `[[:space:]]on[a-z]+=` afin d'éliminer les faux positifs sur les attributs HTML standards.

---

## 8. Retour d'expérience #8 : fusion des sous-issues sur `main` sans branche d'issue parente (issue #23)

### Contexte et constat

L'issue parente `#23` (`[Tech] Optimisation de la boucle QA en local et en CI`) a été découpée en 4 sous-issues GitHub (`subIssues`) ordonnées par dépendances `blockedBy` (`#30` -> `#24` -> `#25` -> `#26`). Une fois les 4 sous-issues terminées, toutes les Pull Requests correspondantes ont été créées avec `main` comme branche de base (`baseRefName: main`) puis mergées directement dans `main`, au lieu d'être regroupées sur une branche dédiée à l'issue parente `#23` avant une intégration finale vers `main`.

| Ordre de livraison | Lot / Sous-issue | Dépendance `blockedBy` | Branche de travail | PR | Branche cible (`base`) | Date de merge (UTC) |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | Lot 4 / `#30` (`QA-4`) | Aucune | `feat/30-ai-qa-loop-optimization` | `#31` | `main` | `2026-12-30 14:10` |
| 2 | Lot 1 / `#24` (`QA-1`) | `#30` | `feat/24-qa-pcov-ci-caches` | `#32` | `main` | `2026-12-30 15:26` |
| 3 | Lot 2 / `#25` (`QA-2`) | `#24` | `feat/25-qa-linters-parallelization` | `#33` | `main` | `2026-12-30 16:26` |
| 4 | Lot 3 / `#26` (`QA-3`) | `#25` | `feat/26-qa-paratest-parallel-phpunit` | `#36` | `main` | `2026-12-31 09:11` |

Deux effets directs ont été constatés à l'issue de la livraison des 4 lots :

1. **Intégration fragmentée sur `main`** : chaque lot a été mergé isolément sur `main` sans passer par une branche d'intégration propre à l'issue `#23`, ce qui empêche de valider l'ensemble du chantier sur une branche dédiée avant de l'exposer sur `main`.
2. **Issue parente `#23` restée ouverte et ré-éligible au planner** : l'issue `#23` est restée `OPEN` (statut `Backlog`, label `agent:analyze`) alors que ses 4 sous-issues sont toutes `CLOSED` (`Done`). Comme `.agents/automations/blueprint-issues-swarm-planner/dispatch.py` bloque une issue `agent:analyze` uniquement tant que `subIssues` contient au moins une issue ouverte, l'issue `#23` redevient éligible au déclenchement planifié du planner alors que l'intégralité de son périmètre est déjà sur `main`.

### Causes racines identifiées

1. **Absence de convention de branche parente dans la gouvernance Git** : `PROJECT.md` et `.agents/rules/git-strategy.md` définissent le nommage de branche par issue (`feat/<numero-issue>-slug-court`) et le découpage en PRs empilées pour une même issue volumineuse (comme les PRs `#18`, `#19` et `#20` pour l'issue `#5`), mais ne prévoient aucune règle pour une issue parente découpée en `subIssues` GitHub.
2. **Champ `parent` interrogé en GraphQL mais inutilisé pour la branche cible** :
   - `.agents/automations/blueprint-issues-swarm-planner/dispatch.py` et `.agents/automations/blueprint-issues-swarm-dev/dispatch.py` récupèrent `parent { number title state }`, mais n'exploitent pas ce champ pour calculer ou transmettre une branche cible ;
   - `.agents/skills/blueprint-issue-plan/SKILL.md` lit l'issue parente uniquement pour le contexte fonctionnel et produit un plan `/swarm` partant de `main` ;
   - `.agents/skills/blueprint-issue-dev/SKILL.md` exécute `castor wt:create <branch>` sans passer l'option `--base` (pourtant déjà disponible dans `.castor/worktree.php`) et crée la draft PR via `gh-agent-gemini pr create --draft` sans `--base`, ce qui cible par défaut `main`.
3. **Absence de garde-fou au merge sur GitHub** : aucune mention obligatoire dans la PR ni aucun contrôle CI n'a signalé que les PRs `#31`, `#32`, `#33` et `#36` relevaient d'une issue parente `#23`. Les merges humains ont donc été validés sur `main` par habitude.
4. **Couplage technique avec `Closes #N` et `blockedBy` sur GitHub** :
   - GitHub ne ferme automatiquement une issue via `Closes #<numero>` que lorsque la Pull Request est mergée dans la branche par défaut du dépôt (`main`), et jamais lors d'un merge dans une branche parente ;
   - dans le workflow actuel, les garde-fous de `dispatch.py`, `blueprint-issue-plan` et `blueprint-issue-dev` vérifient `state == "OPEN"` sur `blockedBy`. Sans adaptation dédiée, merger la PR de `#30` dans une branche parente laisserait `#30` à l'état `OPEN`, ce qui maintiendrait `#24` bloquée.
5. **Absence de distinction entre issue parente conteneur et issue à implémenter** : le pré-filtre de `blueprint-issues-swarm-planner/dispatch.py` traite une issue portant `agent:analyze` dont toutes les `subIssues` sont fermées comme une tâche prête à analyser, sans distinguer une issue qui attend ses prérequis d'une issue parente entièrement couverte par ses sous-issues.

### Workflow à concevoir et mettre en place

Pour éviter que ce cas ne se reproduise sur les prochaines issues découpées en sous-issues, un workflow dédié doit être défini dans `PROJECT.md`, `.agents/rules/git-strategy.md`, les skills `blueprint-issue-*`, les scripts `dispatch.py` et la CI :

1. **Définir la stratégie de branche parente** :
   - formaliser une convention de nommage de branche d'intégration pour les issues parentes (par exemple `epic/<numero-parent>-<slug>` ou `feat/<numero-parent>-<slug>`) ;
   - distinguer explicitement les deux modes possibles sur l'issue parente (par exemple via un label ou un champ dans la description) : livraison sur branche parente dédiée (par défaut pour un chantier multi-lots devant être validé en bloc) ou livraison incrémentale directe sur `main` lorsque chaque sous-issue est autonome en production.
2. **Propager la branche de base dans la planification, le worktree et la PR** :
   - dans `blueprint-issue-plan`, détecter la présence d'une issue `parent` ouverte, indiquer explicitement la branche parente attendue dans le plan et dans le prompt `/swarm`, et bloquer (`agent:blocked`) si la stratégie de branche cible est ambiguë ;
   - dans `blueprint-issue-dev`, vérifier la présence de la branche parente sur `origin` (ou la créer à partir de `main` pour la première sous-issue selon la règle validée), créer le worktree avec `castor wt:create <branch> --base origin/<parent-branch>`, puis ouvrir la draft PR avec `gh-agent-gemini pr create --draft --base <parent-branch>`.
3. **Adapter la gestion de `Closes #N` et `blockedBy` hors `main`** :
   - ne plus dépendre uniquement de `Closes #<sub-issue>` pour débloquer la sous-issue suivante lorsque la PR cible une branche parente ;
   - choisir un mécanisme déterministe pour marquer une sous-issue livrée dans sa branche parente : fermeture automatique de la sous-issue via un workflow GitHub Actions au merge dans la branche parente, ou vérification dans `dispatch.py` et les skills que la sous-issue bloquante possède une PR mergée dans la branche parente (ou un statut dédié).
4. **Gérer la clôture de l'issue parente sans faux déclenchement du planner** :
   - empêcher `blueprint-issues-swarm-planner/dispatch.py` de lancer une analyse sur une issue parente conteneur déjà découpée en `subIssues` (par exemple en excluant un label `epic` / `parent-issue` ou en exigeant une action dédiée) ;
   - prévoir une étape finale de livraison de l'issue parente ouvrant une PR `<parent-branch> -> main` portant `Closes #<numero-parent>`, exécutant la CI complète sur le diff cumulé, puis clôturant l'issue parente au merge sur `main`.
5. **Ajouter un garde-fou CI sur la branche cible des Pull Requests** :
   - vérifier automatiquement en CI que toute PR rattachée à une sous-issue dont le parent utilise une branche d'intégration cible bien cette branche parente et non `main`, afin de bloquer toute erreur de ciblage avant le merge humain.

### Actions immédiates retenues pour l'issue #23

- **Conserver l'historique actuel de `main`** : les 4 PRs (`#31`, `#32`, `#33`, `#36`) sont déjà mergées, validées par la QA et cohérentes entre elles ; aucune réécriture d'historique sur `main` n'est nécessaire.
- **Clôturer l'issue `#23` avant le prochain passage du planner** : retirer le label `agent:analyze` et fermer manuellement l'issue `#23` en référençant les PRs `#31`, `#32`, `#33` et `#36` afin d'éviter un déclenchement inutile de `blueprint-issues-swarm-planner`.
- **Ouvrir une issue dédiée au workflow branche parente** : spécifier et implémenter les 5 évolutions ci-dessus avant de lancer un prochain chantier découpé en sous-issues.
