# Processus de développement assisté par l'IA

Ce document décrit le processus complet de développement utilisé sur ce dépôt pour concevoir, implémenter, vérifier et livrer des changements avec des agents IA. Il couvre uniquement l'organisation du travail, l'outillage, les automatisations et les garde-fous techniques, sans aborder le périmètre fonctionnel ou métier de l'application.

## 1. Vue d'ensemble du cycle de vie

Le développement repose sur une boucle asynchrone pilotée par GitHub Issues, des automatisations planifiées Antigravity, des worktrees Git isolés et des portes qualité automatisées. L'humain reste décisionnaire sur le cadrage, les arbitrages bloquants et l'intégration sur `main`.

```mermaid
flowchart TD
    Issue["1. Issue GitHub (label agent:analyze)"] --> Planner["2. Automatisation Planner (lun-ven 21h00)"]
    Planner --> Plan["Publication du plan et du prompt /swarm (label agent:planned)"]
    Plan --> Decisions{"Décisions humaines requises ?"}
    Decisions -- "Oui" --> Blocked["Commentaire de décisions + label agent:blocked"]
    Blocked --> HumanReply["Réponse humaine en commentaire"]
    HumanReply --> PlannerUpdate["Mise à jour du plan par Planner + retrait agent:blocked"]
    PlannerUpdate --> HumanApprove["Validation humaine (label agent:ready)"]
    Decisions -- "Non" --> HumanApprove
    HumanApprove --> DevAuto["3. Automatisation Dev (lun-ven 21h30, max 1 issue)"]
    DevAuto --> Swarm["4. Développement /swarm dans un worktree dédié"]
    Swarm --> QA["5. QA locale (qa:fast puis qa) et passe code-review"]
    QA --> Delivery["6. Draft PR + rapport HTML en artifact GitHub (In review)"]
    Delivery --> CI["7. CI GitHub Actions + relecture humaine"]
    CI --> Merge["8. Merge humain sur main (fermeture via Closes #N)"]
```

## 2. Fichiers de cadrage et gouvernance

Avant toute action, les agents lisent un socle de fichiers versionnés dans le dépôt qui définit les règles du projet :

| Fichier | Rôle dans le processus IA |
| --- | --- |
| `AGENTS.md` | Règles techniques, obligation de worktree isolé, fonctionnement du mode `/swarm`, boucles QA (`qa:fast` et `qa`), règles Docs-as-Code, politique Composer, style de rédaction et usage de `castor mate`. |
| `docs/PROJECT.md` | Conventions de branches et de Pull Requests, workflow des labels GitHub `agent:*`, chemins de documentation et matrice de permissions (actions autonomes contre actions soumises à validation humaine). |
| `.agents/rules/git-strategy.md` | Stratégie Git : commits atomiques au format Conventional Commits, préservation de l'historique sans squash et découpage en PRs empilées au-delà de 800 à 1 000 lignes. |
| `.agents/skills/` | Skills spécialisés chargés à la demande (équipe `symfony-*`, `code-review`, `symfony-delivery-report`, diagnostics runtime `mate-*`). Voir [Agents et skills](agents.md). |
| `.agents/automations/` | Export versionné des automatisations planifiées Antigravity (`sidecar.json` et `dispatch.py`) et procédure d'installation locale dans `.agents/automations/README.md`. |

## 3. Pilotage par GitHub Issues

Chaque tâche transite par une machine à états matérialisée par quatre labels `agent:*`, trois statuts GitHub (`Draft`, `In progress`, `In review`) et deux marqueurs HTML dans les commentaires.

### Labels et statuts

| Élément | Rôle |
| --- | --- |
| Statut `Draft` | Brouillon en cours de rédaction : ignoré par toutes les automatisations. |
| Label `agent:analyze` | L'issue est prête pour l'analyse du code et la rédaction d'un plan d'implémentation. |
| Label `agent:planned` | Un plan structuré est publié en commentaire et attend une validation ou un retour humain. |
| Label `agent:blocked` | Une décision humaine manque (dépendance Composer, ambiguïté technique, arbitrage sécurité ou API). L'implémentation est bloquée tant que le label est présent. |
| Label `agent:ready` | Le plan est validé par l'humain et prêt à être développé. |
| Statut `In progress` | Une session `/swarm` est en cours sur l'issue. Une seule issue `agent:*` peut être `In progress` à la fois. |
| Statut `In review` | La draft PR et le rapport HTML de livraison sont publiés ; l'issue attend la relecture et le merge humains. |

### Marqueurs de commentaires

Les automatisations identifient et mettent à jour leurs commentaires de manière idempotente grâce à deux marqueurs placés sur la première ligne :

- `<!-- blueprint-swarm-plan -->` : commentaire principal contenant l'analyse technique, le plan d'implémentation et le prompt `/swarm` prêt à l'emploi.
- `<!-- blueprint-human-decisions -->` : commentaire séparé, court et numéroté (`1.`, `2.`, ...) listant uniquement les décisions attendues avec une option recommandée pour chaque point.

### Machine à états d'une issue

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Analyze: "Retrait de Draft + label agent:analyze"
    Analyze --> Planned: "Plan publié (sans blocage)"
    Analyze --> PlannedBlocked: "Plan + décisions publiés (agent:planned, agent:blocked)"
    PlannedBlocked --> Planned: "Réponses humaines intégrées au plan"
    Planned --> Planned: "Nouveau commentaire humain -> mise à jour du plan"
    Planned --> Ready: "Validation humaine (label agent:ready)"
    Ready --> InProgress: "Déclenchement Dev /swarm"
    InProgress --> BlockedDev: "Ambiguïté ou dépendance non autorisée (agent:blocked)"
    BlockedDev --> Ready: "Réponse humaine + retour agent:ready"
    InProgress --> InReview: "Draft PR + artifact HTML publiés"
    InReview --> [*]: "Merge humain de la PR (Closes #N)"
```

En complément des labels, les automatisations vérifient les dépendances GitHub natives (`blockedBy` et `subIssues`). Une issue possédant au moins un bloqueur ou une sous-issue encore ouverte (`OPEN`) reste en attente sans consommer de session IA.

## 4. Automatisations planifiées et exécution ciblée sur une issue

La procédure métier de planification et de développement d'issues repose sur deux skills versionnés utilisés comme source de vérité unique : `.agents/skills/blueprint-issue-plan/SKILL.md` et `.agents/skills/blueprint-issue-dev/SKILL.md`. Les deux sidecars planifiés Antigravity exportés dans `.agents/automations/` exécutent un pré-filtre Python déterministe (`dispatch.py`) puis délèguent directement à ces skills via `agentapi new-conversation`.

| Automatisation | Skill source de vérité | Horaire (Europe/Paris) | Plafond par exécution | Déclencheur |
| --- | --- | --- | --- | --- |
| `blueprint-issues-swarm-planner` | `blueprint-issue-plan` | Lundi à vendredi à 21h00 | 3 conversations | Issues `agent:analyze` débloquées (hors `Draft`) et issues `agent:planned` ayant reçu un nouveau commentaire humain plus récent que le plan. |
| `blueprint-issues-swarm-dev` | `blueprint-issue-dev` | Lundi à vendredi à 21h30 | 1 conversation | Première issue `agent:ready` débloquée (hors `Draft`, `In review` et `agent:blocked`) disposant d'un plan validé, uniquement si aucune issue `agent:*` n'est déjà `In progress`. |

### Exécution ciblée à la demande (même procédure et garde-fous stricts)

Pour traiter une issue GitHub précise sans attendre la planification horaire, deux points d'entrée réutilisent les mêmes skills et le wrapper `gh-agent-gemini` (`agent-gemini-sferey-pro[bot]`) :

- **Invocation directe dans Antigravity** : `/blueprint-issue-plan <numero>` ou `/blueprint-issue-dev <numero>`.
- **Lancement CLI isolé via Castor** : `castor agent:plan <numero>` ou `castor agent:dev <numero>` (options `--dry-run`, `--ignore-local-state`, `--print`, `--model`, `--effort`, `--launcher`, `--mode`), qui exécute `dispatch.py --issue <numero>` puis ouvre une session `agy`.

Les garde-fous stricts restent actifs en mode manuel (issue `OPEN`, statut autorisé hors `Draft`, labels `agent:*` attendus, aucun bloqueur `blockedBy` ni sous-issue `subIssues` ouvert, verrou mono-issue `In progress` et présence du commentaire de plan pour le développement). L'option `--ignore-local-state` ignore uniquement la déduplication des fichiers d'état locaux et ne contourne jamais les contrôles GitHub.

### Propriétés de sécurité et d'idempotence

- **Pré-filtre déterministe** : si aucune issue ne remplit les conditions, le script se termine sans appeler de modèle.
- **État local hors dépôt** : chaque script enregistre les numéros d'issues déjà déclenchées et l'empreinte des commentaires déjà relus dans `~/.local/state/blueprint-automations/` (`planner_state.json` et `dev_state.json`), puis purge automatiquement les entrées qui ne correspondent plus aux issues ouvertes.
- **Sandbox et permissions explicites** : chaque `sidecar.json` déclare les chemins en lecture seule (`~/.config/gh-app` et le wrapper `gh-agent-gemini`, isolés de `~/.config/gh`), en lecture-écriture (`~/.local/state/blueprint-automations`), l'hôte HTTP autorisé (`api.github.com`), le workspace cible et la liste exacte des commandes autorisées (`access_grants`). Les actions GitHub sont ainsi attribuées à la GitHub App `agent-gemini-sferey-pro[bot]` (voir [Authentification GitHub App des automatisations](github-app-automations.md)).
- **Exécution à blanc** : chaque script accepte `--dry-run` (en mode planifié comme avec `--issue <numero>`) pour vérifier la requête GraphQL et les garde-fous sans déclencher de conversation ni écrire l'état local.

## 5. Modes d'exécution IA : orchestration et `/swarm`

Selon la taille de la tâche, deux modes d'exécution coexistent sur les mêmes skills `.agents/skills/`.

### Orchestration séquentielle (`symfony-orchestrator`)

Pour les tâches ciblées ou les interventions interactives, `symfony-orchestrator` délègue séquentiellement à des sous-agents spécialisés sans écrire de code applicatif lui-même :

1. `symfony-architect` (lecture seule, ADRs sur demande) : conception et découpage des fichiers.
2. `symfony-developer` (écriture sur `src/`, `config/`, `templates/`) : implémentation.
3. `symfony-tests` (écriture sur `tests/`, `mocks/`) : reproduction de bug, PHPUnit, contrats Pact, WireMock, Infection.
4. `symfony-docs` (écriture sur `docs/`, `docs/CONTEXT.md`, `docs/PROJECT.md`, `README.md`) : mise à jour Docs-as-Code.
5. `symfony-qa` : exécution des boucles QA et corrections mécaniques.
6. `symfony-reviewer` (lecture seule) : audit final du `git diff`.

Le détail des profils de routage (nouvelle fonctionnalité, correction de bug, refactorisation) figure dans [Agents et skills](agents.md).

### Exécution parallèle en mode `/swarm`

Pour les issues développées de bout en bout (notamment via l'automatisation Dev), un coordinateur pilote un essaim compact de workers spécialisés sur un tableau de messages partagé :

- **Worktree obligatoire avant toute écriture** : le coordinateur crée d'abord le worktree dédié via `castor wt:create <branch>` et transmet son chemin à chaque worker.
- **Découpage par vagues sans collision** : deux workers ne modifient jamais le même fichier en parallèle. Les contrats structurants publiés en fin de vague 1 sont vérifiés par le coordinateur avant de lancer la vague 2.
- **Couplage strict aux skills** : chaque brief de worker référence le skill `.agents/skills/symfony-*` correspondant et fixe `@coordinator [done]` comme critère de fin. Le coordinateur envoie un message d'action distinct par worker mentionné.
- **Séquencement de la documentation** : le worker `docs` démarre après les workers de code lorsque les noms exacts de classes, routes ou DTOs ne sont pas déjà figés dans un ADR.
- **Binôme de contrôle en lecture seule** :
  - un worker `verifier` exécute la QA (`castor qa:fast --no-fix` en itération rapide, `castor qa` avant livraison) et vérifie une checklist numérotée d'invariants (dont `castor sf debug:container --tag=<tag>` pour tout nouveau tag ou `_instanceof`) ;
  - un worker `code-reviewer` audite les cas limites (Unicode, longueurs de colonnes SQL, réinitialisation `ResetInterface` en mode worker FrankenPHP, angles morts pour Infection).

Les retours d'expérience issus des sessions précédentes sont documentés dans [Retours d'expérience `/swarm`](swarm.md).

### Diagnostic runtime avec AI Mate

En cas d'erreur à l'exécution ou de doute sur le câblage du conteneur, les agents interrogent le runtime applicatif via `castor mate` (`symfony/ai-mate` et ses extensions Symfony et Monolog) plutôt que de deviner par lecture statique. Les sept skills `mate-*` couvrent le triage de requête, le profiler, les logs Monolog, l'inspection du conteneur DI, le diagnostic `.env` (sans exposer les secrets), l'environnement PHP et les versions Composer installées.

## 6. Isolation par worktrees Git et stratégie Git

### Worktrees Git et Docker isolés

Aucune tâche de développement ne modifie directement `main` dans l'arbre de travail principal. Chaque tâche s'exécute dans un worktree dédié créé par Castor :

```console
castor wt:create feat/42-slug-court
castor wt:list
castor wt:remove feat/42-slug-court
```

Chaque worktree reçoit son propre projet Docker Compose (`.env.worktree` et `compose.worktree.yaml`), sa propre base PostgreSQL (en `tmpfs` par défaut, avec les clones `app_test1..N` utilisés par ParaTest), ses volumes Caddy et ses ports hôtes dédiés. Plusieurs agents ou sessions peuvent ainsi travailler et lancer leurs tests simultanément sans conflit. Les options avancées sont détaillées dans [Exécuter plusieurs worktrees Git](../guides/worktrees.md).

### Commits atomiques et Pull Requests

La règle `.agents/rules/git-strategy.md` encadre l'historique Git :

- **Commits atomiques** : chaque worker crée ses propres commits ciblés par couche ou étape, au format Conventional Commits (`feat(...)`, `fix(...)`, `refactor(...)`, `test(...)`, `docs(...)`, `chore(...)`).
- **Intégration sans squash** : le coordinateur conserve l'historique atomique des workers (`git rebase`, `git cherry-pick` ou `git merge --no-ff`).
- **Draft Pull Request** : la livraison passe par une branche poussée sur le dépôt distant (jamais sur `main`, jamais de force-push) et une draft PR contenant `Closes #<numero>`.
- **Découpage par volume** : si le changement dépasse 800 à 1 000 lignes, il est découpé en plusieurs PRs incrémentales ou empilées, avec `Closes #<numero>` sur la dernière PR.

## 7. Portes qualité, revue de code et rapport de livraison

Le processus sépare les contrôles rapides d'itération des contrôles lourds de livraison.

### Boucles QA locales (Castor)

| Boucle | Commande | Moment d'exécution | Contenu principal |
| --- | --- | --- | --- |
| Boucle rapide | `castor qa:fast` (`--no-fix`, `--no-test`) | Pendant le développement et après chaque vague | PHP-CS-Fixer, PHPStan, PHPArkitect, linters Symfony (`container`, `yaml`, `twig`), validation du schéma Doctrine, `castor docs:check`, ParaTest sans couverture PCOV (`XDEBUG_MODE=off`). |
| Boucle CI complète | `castor qa` | Avant ouverture de PR ou sur demande explicite | Tout `qa:fast` + couverture PCOV partagée avec Infection, tests de contrat Pact (consumer et provider), tests de mutation Infection et génération des rapports QA dans `build/qa/` (`report.json`, `infection-summary.json`). |

Pour cibler les tests de mutation sur les lignes modifiées du diff Git, la tâche `castor infection --diff` exécute Infection avec `--git-diff-lines` et PCOV. Le détail du tableau de bord QA local est décrit dans [Rapport QA](../guides/qa-report.md).

### Passe de revue de code obligatoire

Avant toute ouverture de PR, une passe du skill `code-review` est exécutée sur l'ensemble du diff. Tous les constats techniques sont corrigés et revalidés par la QA. Si la revue met en évidence un arbitrage métier ou de sécurité qui n'a pas été tranché, l'agent publie la question sur l'issue, passe son label à `agent:blocked` et interrompt la livraison.

### Rapport de livraison HTML autonome

En fin de développement, le skill `symfony-delivery-report` génère un rapport local dans `build/reports/issue-<numero>-report.html` (dossier ignoré par Git) à partir des faits mesurés (contexte Git, métriques `build/qa/report.json`, endpoints, événements, documentation et points d'attention de mise en production) :

- HTML5 et CSS inline uniquement, sans `<script>` et sans ressource externe ;
- aucun diff brut complet ni liste exhaustive fichier par fichier (renvoi direct vers la PR et son onglet `/files`) ;
- publication idempotente sur l'issue GitHub en artifact `embedded_html` nommé `Rapport livraison issue <numero>`, accompagnée d'un commentaire récapitulatif liant la draft PR et l'artifact.

### CI GitHub Actions et porte Docs-as-Code

La validation CI sur GitHub Actions sépare la pipeline principale et la porte documentaire de Pull Request en deux workflows.

À chaque push sur `main`, sur les événements `pull_request` par défaut et sur `workflow_dispatch`, `.github/workflows/ci.yaml` exécute quatre jobs :

1. **Lint (Docker, Shell, Compose)** (`lint`) : Hadolint (`Dockerfile`), ShellCheck (`frankenphp/docker-entrypoint.sh`, `scripts/qa-lint.sh`, `scripts/qa-static-ci.sh`, `scripts/prepare-test-databases.sh`, `.github/scripts/*.sh` et `tests/ci/*.sh`) et validation des fichiers Docker Compose.
2. **Docs (Markdown, Links & Build)** (`docs`) : `markdownlint-cli2`, vérification des liens internes (`lychee`) et build strict MkDocs Material (`mkdocs build --strict`).
3. **Tests & PHP QA** (`tests`) : exécution sur la surcharge `compose.ci.yaml` (`XDEBUG_MODE=off`, caches Composer, PHPStan et PHP-CS-Fixer) : `composer validate --strict`, `composer audit --locked`, PHP-CS-Fixer, PHPStan, PHPArkitect, linters Symfony, export OpenAPI, migrations et validation du schéma Doctrine, ParaTest avec couverture PCOV (`build/qa/infection-coverage/`), contrats Pact (consumer et provider) et Infection (`--coverage=build/qa/infection-coverage`, `--min-msi=85`, `--min-covered-msi=90`).
4. **Build Prod Image** (`build-prod`) : construction de l'image `frankenphp_prod` (`--no-dev`).

En parallèle sur les Pull Requests, le workflow dédié `.github/workflows/docs-pr-gate.yaml` (`Docs PR Gate`) exécute `.github/scripts/docs-pr-gate.sh` sur les événements `opened`, `synchronize`, `reopened`, `edited`, `labeled` et `unlabeled`. Conformément à [ADR-0005](../adr/0005-documentation-continue-docs-as-code.md), toute modification dans `src/` ou `config/` impose une mise à jour documentaire (`docs/`, `docs/CONTEXT.md`, `docs/PROJECT.md`, `AGENTS.md` ou `README.md`), le label GitHub `no-doc-needed` ou la case `no-doc-needed` cochée avec un motif réel non vide dans la description de la Pull Request. Cette séparation permet de réévaluer automatiquement la porte documentaire dès que la description ou les labels de la Pull Request changent, sans relancer les jobs de build et de tests PHP.

## 8. Garde-fous et frontière humain / IA

Les limites d'autonomie définies dans `docs/PROJECT.md` et `AGENTS.md` garantissent qu'aucune action irréversible ou structurante n'est exécutée sans validation humaine :

| Domaine | Autonomie de l'IA | Validation humaine obligatoire |
| --- | --- | --- |
| GitHub Issues | Lire les issues et commentaires, publier ou mettre à jour les plans, gérer les labels `agent:*`, publier l'artifact de livraison. | Fermer ou supprimer une issue manuellement, modifier milestones ou priorités, trancher les points `agent:blocked`. |
| Git et Pull Requests | Créer des worktrees et branches de travail, créer des commits atomiques, pousser sur la branche de travail, ouvrir des draft PRs. | Merger dans `main`, effectuer un force-push, supprimer une branche distante. |
| Dépendances Composer | Lire `composer.json`, `composer.lock` et `symfony.lock`, proposer un composant Symfony ou tiers adapté. | Exécuter `composer require`, `composer update` ou `composer remove` (sauf autorisation explicite dans la consigne ou l'issue). |
| Documentation | Ajouter ou mettre à jour les pages Markdown dans la même PR que le code, vérifier avec `castor docs:check`. | Supprimer une page existante (les pages obsolètes sont marquées dépréciées), déployer manuellement ou publier vers un outil externe. |
| Escalade | Corriger les erreurs QA et de revue de code dans la limite de trois itérations sur un même blocage. | Arbitrer tout blocage persistant au-delà de trois itérations ou toute ambiguïté de spécification. |
