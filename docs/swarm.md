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
