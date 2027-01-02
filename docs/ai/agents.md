# Agents et skills du projet

Ce document recense les agents spécialisés, les skills de diagnostic runtime et les règles de gouvernance définis dans ce dépôt pour assister le développement sur Blueprint (Symfony 8.2, PHP 8.5, DDD et CQRS).

## 1. Fichiers de cadrage

Trois fichiers à la racine encadrent le comportement des agents avant toute action :

| Fichier | Rôle |
| --- | --- |
| `AGENTS.md` | Conventions techniques Symfony 8.2, isolation par worktree Git (`castor wt:create`), boucles QA (`qa:fast` et `qa`), règles Docs-as-Code, style de rédaction et usage de `castor mate`. |
| `docs/PROJECT.md` | Annuaire opérationnel du dépôt : conventions de branches et PR, workflow de labels GitHub Issues (`agent:*`), chemins de documentation et matrice de permissions des agents. |
| `docs/CONTEXT.md` | Index des Bounded Contexts, glossaire métier et liens vers les fiches de domaine dans `docs/domain/`. |

## 2. Équipe d'agents Symfony

Les agents spécialisés sont définis sous forme de skills dans `.agents/skills/symfony-*/SKILL.md`. L'agent `symfony-orchestrator` coordonne les six rôles suivants sans modifier directement le code applicatif.

| Agent / Skill | Chemin | Écriture | Périmètre et responsabilité |
| --- | --- | --- | --- |
| `symfony-orchestrator` | `.agents/skills/symfony-orchestrator/SKILL.md` | Non | Planifie le travail, sélectionne les rôles utiles, transmet les consignes et applique les portes qualité. |
| `symfony-architect` | `.agents/skills/symfony-architect/SKILL.md` | Non (ADRs sur demande) | Conçoit les Bounded Contexts DDD, commandes et requêtes CQRS, événements de domaine, types d'erreurs RFC 9457 et ADRs (`docs/adr/`). |
| `symfony-developer` | `.agents/skills/symfony-developer/SKILL.md` | Oui (`src/`, `config/`, `templates/`) | Implémente le code PHP 8.5 et Symfony 8.2 dans les couches Domain, Application, Infrastructure et UserInterface selon `AGENTS.md`. |
| `symfony-tests` | `.agents/skills/symfony-tests/SKILL.md` | Oui (`tests/`, `mocks/`) | Reproduit les bugs par un test en échec, écrit les tests PHPUnit (unitaires, intégration, fonctionnels), maintient les contrats Pact et les stubs WireMock, et exécute Infection sur demande. |
| `symfony-docs` | `.agents/skills/symfony-docs/SKILL.md` | Oui (`docs/`, `docs/CONTEXT.md`, `docs/PROJECT.md`, `README.md`) | Met à jour la documentation Docs-as-Code à partir du `git diff`, des tests et des contrats générés (`openapi.json`, `/problems`, `phparkitect.php`). |
| `symfony-qa` | `.agents/skills/symfony-qa/SKILL.md` | Oui (corrections mécaniques) | Exécute `castor qa:fast` pendant les itérations et `castor qa` en porte finale (PHP-CS-Fixer, PHPStan, PHPArkitect, linters Symfony, schéma Doctrine, `castor docs:check`). |
| `symfony-reviewer` | `.agents/skills/symfony-reviewer/SKILL.md` | Non | Audite le `git diff` en lecture seule (pureté des couches, sécurité Symfony, performances Doctrine, couverture de tests, conventions) et émet un verdict. |
| `new-search` | `.agents/skills/new-search/SKILL.md` | Oui (après validation du plan) | Guide la conception et l'implémentation de bout en bout d'un endpoint de recherche paginée `Search<Aggregates>` selon [ADR-0006](../adr/0006-paginated-listings-and-search-architecture.md) et [docs/guides/listings.md](../guides/listings.md). |
| `blueprint-issue-plan` | `.agents/skills/blueprint-issue-plan/SKILL.md` | Non (commentaires et labels GitHub) | Source de vérité unique pour analyser une issue GitHub ciblée (`agent:analyze`) ou mettre à jour un plan existant (`agent:planned`) sous l'identité `agent-gemini-sferey-pro[bot]` avec garde-fous stricts. Invocable par `/blueprint-issue-plan <numero>`, `castor agent:plan <numero>` ou l'automatisation planner. |
| `blueprint-issue-dev` | `.agents/skills/blueprint-issue-dev/SKILL.md` | Oui (dans un worktree Castor dédié) | Source de vérité unique pour développer une issue GitHub prête (`agent:ready`) via `swarm`, `code-review`, draft PR et rapport HTML `symfony-delivery-report` sous l'identité `agent-gemini-sferey-pro[bot]` avec garde-fous stricts. Invocable par `/blueprint-issue-dev <numero>`, `castor agent:dev <numero>` ou l'automatisation dev. |

### Chaîne d'orchestration

```mermaid
flowchart LR
    Orch["symfony-orchestrator"] --> Arch["symfony-architect"]
    Arch --> Dev["symfony-developer"]
    Dev --> Tests["symfony-tests"]
    Tests --> Docs["symfony-docs"]
    Docs --> QA["symfony-qa"]
    QA --> Rev["symfony-reviewer"]
    Rev -- "CHANGES_REQUESTED" --> Dev
```

### Profils de routage

La référence `.agents/skills/symfony-orchestrator/references/workflow.md` définit trois séquences selon la nature de la tâche :

- **Nouvelle fonctionnalité ou Bounded Context** : `symfony-architect` -> `symfony-developer` -> `symfony-tests` -> `symfony-docs` -> `symfony-qa` (`qa:fast` puis `qa` avant merge) -> `symfony-reviewer`.
- **Correction de bug** : `symfony-tests` (test de reproduction en échec) -> `symfony-developer` (correctif minimal) -> `symfony-tests` (validation) -> `symfony-docs` (si contrat ou invariant modifié) -> `symfony-qa` (`qa:fast`) -> `symfony-reviewer`.
- **Refactorisation** : `symfony-architect` (si les frontières changent) -> `symfony-tests` (tests de référence) -> `symfony-developer` -> `symfony-docs` (si nécessaire) -> `symfony-qa` (`qa:fast`) -> `symfony-reviewer`.

Règles de coordination appliquées par l'orchestrateur :

- Réutiliser les sous-agents déjà actifs via leur identifiant de conversation plutôt que d'en créer des doublons.
- Fournir à chaque passage de relais l'objectif, le contexte (fichiers et sorties amont), les contraintes et les critères de fin.
- Escalader à l'utilisateur si une boucle QA ou revue dépasse trois itérations sur le même problème.

## 3. Skills de diagnostic runtime (AI Mate)

Le projet embarque `symfony/ai-mate` avec les extensions `symfony/ai-monolog-mate-extension` et `symfony/ai-symfony-mate-extension`. Les outils sont invoqués exclusivement via `castor mate` afin d'interroger le runtime exact du conteneur applicatif.

Les sept skills correspondants sont installés dans `.agents/skills/mate-*/SKILL.md` (et synchronisés dans `.claude/skills/`) :

| Skill | Cas d'utilisation |
| --- | --- |
| `mate-symfony-request-triage` | Premier point d'entrée lorsqu'une requête a échoué sans savoir si la cause se trouve dans le profiler, les logs ou le conteneur. |
| `mate-symfony-profiler-debugging` | Analyse d'une requête précise ayant échoué (5xx) ou été lente à partir de son profil Symfony. |
| `mate-symfony-log-investigation` | Recherche de tendances, fréquences ou traces d'erreurs sur plusieurs requêtes dans les logs Monolog. |
| `mate-symfony-service-inspection` | Diagnostic du conteneur d'injection de dépendances : service introuvable, mauvaise implémentation, tag autoconfiguré ou décorateur. |
| `mate-symfony-dotenv-diagnostics` | Diagnostic des fichiers `.env` et des variables d'environnement sans afficher les secrets en clair. |
| `mate-php-environment-check` | Vérification de la version de PHP, du système d'exploitation et des extensions chargées dans le runtime. |
| `mate-system-information` | Vérification des versions de paquets réellement installées à partir de `composer show` et `composer.lock`. |

Commandes utiles :

```console
castor mate tools:list
castor mate tools:inspect <tool>
castor mate tools:call <tool> --format=json
```

## 4. Workflow GitHub Issues et permissions

Le suivi des tickets GitHub repose sur quatre labels définis dans `docs/PROJECT.md` :

| Label | Signification |
| --- | --- |
| `agent:analyze` | L'issue est prête pour analyse et rédaction d'un plan d'implémentation. |
| `agent:planned` | Le plan est publié en commentaire et attend une validation humaine. |
| `agent:ready` | Le plan est validé et prêt pour l'implémentation. |
| `agent:blocked` | Une information manque ou une ambiguïté nécessite une décision humaine. |

Les garde-fous de `docs/PROJECT.md` (Section 7) s'appliquent à tous les agents :

- **Autorisé en autonomie** : lire les issues, commenter un plan, gérer les labels `agent:*`, créer des branches de travail dans un worktree dédié, pousser sur ces branches et ouvrir des draft Pull Requests.
- **Soumis à validation humaine** : merger dans `main`, effectuer un force-push, supprimer des branches distantes, fermer ou supprimer une issue manuellement, déployer manuellement, supprimer une page de documentation existante ou ajouter un paquet Composer (`composer require`, sauf autorisation explicite dans le prompt).

## 5. Travail en parallèle

- Chaque tâche agentique s'exécute dans un worktree Git et Docker isolé créé via `castor wt:create <branch>` (voir [Exécuter plusieurs worktrees Git](../guides/worktrees.md)).
- Pour les sessions multi-agents `/swarm`, les règles opérationnelles (worktree, choix du mode `workspace`, couplage aux skills `.agents/skills/symfony-*`, binôme `verifier` et `code-reviewer`) sont définies dans `AGENTS.md` et `.agents/skills/symfony-orchestrator/references/workflow.md` ; l'historique des sessions passées est consigné dans [Retours d'expérience `/swarm`](swarm.md).
