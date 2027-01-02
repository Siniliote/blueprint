# AGENTS.md

Application Symfony 8.2 / PHP 8.5 hébergée dans `api/` (monté sur `/app` dans
le conteneur Docker `php`). Les chemins internes Symfony (`src/`, `config/`,
`tests/`, `bin/`, `scripts/`, `mate/`) correspondent sur l'hôte à `api/src/`,
`api/config/`, `api/tests/`, `api/bin/`, `api/scripts/` et `api/mate/`.
Vérifiez `api/composer.json` et `api/symfony.lock` avant de supposer qu'un
paquet est installé.

## Interdits absolus

- **Jamais sur `main`** : créez toujours une branche dans un worktree dédié via
  `castor wt:create <branch>` avant toute modification de fichier.
- **Jamais de dépendance Composer sans validation** : toute commande
  `composer require`, `composer update` ou `composer remove` (y compris pour un
  composant Symfony officiel) exige une validation humaine explicite, sauf
  autorisation dans la demande utilisateur ou le prompt `/swarm`.
- **Jamais d'affaiblissement des garde-fous** : ne modifiez pas les seuils de
  `api/phpstan.dist.neon` ou `api/phparkitect.php` et n'ajoutez pas
  `@phpstan-ignore` sans issue upstream documentée.
- **Jamais de commandes Docker/PHP brutes en contournant Castor** : exécutez
  Symfony, PHPUnit, Doctrine, Mate et QA via `castor` depuis la racine du
  worktree afin de respecter l'isolation `.env.worktree`.
- **Jamais de secret commité** : `.env` contient uniquement des valeurs par
  défaut ; les secrets vont dans `.env.local` (ignoré par git) ou
  `castor sf secrets:set`.

## Routage et sources de vérité

| Besoin | Source à lire en premier |
| --- | --- |
| Outils externes, issues GitHub, Bruno, permissions agents | `docs/PROJECT.md` |
| Vocabulaire métier, acteurs, Bounded Contexts | `docs/CONTEXT.md` puis `docs/domain/<context>.md` |
| Implémentation PHP / DDD / CQRS / RFC 9457 | `.agents/skills/symfony-developer/SKILL.md` |
| Tests PHPUnit, Pact, WireMock, Infection | `.agents/skills/symfony-tests/SKILL.md` |
| Portes QA locales et CI | `.agents/skills/symfony-qa/SKILL.md` |
| Orchestration et mode `/swarm` | `.agents/skills/symfony-orchestrator/references/workflow.md` |
| Stratégie de commits atomiques et PRs | `.agents/rules/git-strategy.md` |

## Exécution et worktrees (Castor + Docker)

- Créez un worktree isolé avec `castor wt:create <branch>` (jamais
  `git worktree add` seul ; utilisez `--no-start --no-copy-vendor` pour un
  changement documentaire pur). Si un worktree existe sans `.env.worktree`,
  exécutez `castor wt:init`.
- Utilisez `castor wt:list` pour lister les worktrees et `castor wt:remove
  <target>` pour nettoyer un worktree terminé (conteneurs, volumes et branche).
- Commandes quotidiennes dans un worktree : `castor up`, `castor down`,
  `castor sf <commande>`, `castor test`, `castor migrate`, `castor mate`.
- Il est inutile de vider le cache en `dev` : le kernel reconstruit ce qui a
  changé. En cas d'erreur runtime, inspectez l'application avec `castor mate`
  (`monolog-search`, `symfony-profiler-list`, `symfony-services`) avant de
  modifier le code.

## Configuration Symfony 8.2

- Configurez chaque composant sous sa propre clé racine (`messenger:`, `cache:`,
  `mailer:`, `validation:`), et non sous `framework:`.
- Lisez `api/config/reference.php` (et `api/config/schema.json`) au lieu de
  deviner une option. Ne définissez jamais une option à sa valeur par défaut.
- Préférez les attributs PHP aux fichiers YAML (`#[Route]`, `#[IsGranted]`,
  `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, `#[Autowire]`,
  `#[Target]`). Les services sont autowirés et autoconfigurés.
- Dans `api/config/services.yaml`, utilisez des globs par sous-namespace
  (`../src/*/Domain/Security/{*Scope,*Node,*ResourceContext}.php`) plutôt que
  des exclusions manuelles par fichier afin d'éviter les collisions entre
  Bounded Contexts.
- Mappez les requêtes HTTP avec `#[MapRequestPayload]` et `#[MapQueryString]`
  au lieu de `json_decode()`.
- Avant d'ajouter une bibliothèque tierce, vérifiez si un composant Symfony
  répond au besoin (`Lock`, `Cache`, `HttpClient`, `Mailer`, `Messenger`,
  `Scheduler`, `RateLimiter`, `Workflow`).

## Structure et sous-namespaces par couche

Dans chaque Bounded Context (`api/src/<Context>/`), respectez cette
arborescence :

- `Domain/` : `Entity/`, `Event/`, `Exception/`, `Listing/`, `Repository/`,
  `Service/`, `ValueObject/` (`Aggregate/`, `Pagination/`, `Security/` dans
  `api/src/Shared/Domain/`).
- `Application/` : `Command/`, `Query/`, `DTO/`, `Listing/` (`Bus/`,
  `DataLoader/`, `Pagination/` dans `api/src/Shared/Application/`).
- `Infrastructure/` : `Persistence/Doctrine/` (et `Persistence/Doctrine/Listing/`
  pour les finders et filtres), `Id/`, `Problem/`, `Resolver/`, `Validation/`
  (`Bus/Messenger/`, `Doctrine/`, `Http/EventListener/`, `Security/` dans
  `api/src/Shared/Infrastructure/`).
- `UserInterface/` : `Http/Controller/`, `Http/Payload/` (`OpenApi/` dans
  `api/src/Shared/UserInterface/`).

## Mode /swarm

Les détails opérationnels et modèles de briefs sont dans
`.agents/skills/symfony-orchestrator/references/workflow.md`. Règles socles :

- Créez le worktree via `castor wt:create <branch>` avant de lancer des workers
  d'écriture ; ne faites jamais éditer le même fichier en parallèle par deux
  workers.
- Chaque worker d'écriture crée ses commits atomiques (Conventional Commits) et
  le coordinateur préserve cet historique sans squash.
- Référencez le skill `.agents/skills/symfony-*` dans chaque brief, demandez
  `@coordinator [done]` en critère de fin et n'envoyez qu'une `@mention`
  d'action par `post_message`.
- Gardez le coordinateur léger (ne pas lire `docs/domain/*.md`,
  `phparkitect.php` ou `build/qa/report.json` ; utiliser `--jq` et
  `build/qa/summary.json`) et lancez `/compact` au-delà de 150 000 tokens.
- Ne jamais appeler `swarm(action="model", name="all")` (bloqué par
  `.agents/hooks.json`) : ciblez les workers nommément.
- Sur le board `/swarm` uniquement, rédigez les messages `post_message` en
  format compact et télégraphique.

## Tests et boucles QA

Toutes les tâches QA Castor tournent avec `XDEBUG_MODE=off` et la couverture
utilise PCOV. `castor test` exécute la `Project Test Suite` en parallèle via
ParaTest (`TEST_TOKEN` isole base, cache et lock par worker : ne partagez aucun
état global entre tests). Utilisez `MessengerAssertionsTrait::consumeQueuedMessages()`
pour tester les handlers asynchrones, `ClockSensitiveTrait::mockTime()` pour le
temps et `#[UseRecord]` pour rejouer des appels HTTP externes.

| Rôle | Commandes autorisées | Interdit |
| --- | --- | --- |
| Workers d'écriture (`symfony-developer`, `symfony-tests`, workers `/swarm`) | `castor qa:changed` (avant chaque commit atomique) + `castor test -- --no-progress --colors=never <dossier>` ou `--filter=<Test>` ; `castor sf lint:container` / `doctrine:schema:validate --skip-sync` uniquement si `config/`, DI ou entités modifiés | `castor qa:fast` complet, `castor qa`, `castor cs` suivi de `castor cs-fix` |
| `verifier` (lecture seule) | `castor qa:fast --no-fix --compact` en itération rapide, puis `castor qa` une fois avant merge | Toute édition de fichier |
| `symfony-qa` | `castor qa:fast --compact` (correction mécanique CS), puis `castor qa` avant merge ou sur demande | Lancer Infection/Pact après chaque micro-modification |
| Mutation ciblée | `castor infection --diff` sur les lignes modifiées de la branche | Exécution répétée en cours d'itération |

## Documentation (Docs-as-Code)

- Respectez `docs/adr/0005-documentation-continue-docs-as-code.md` et
  `docs/PROJECT.md` (Section 5) : `docs/adr/`, `docs/domain/` (indexé dans
  `docs/CONTEXT.md`), `docs/features/`, `docs/ops/`.
- Ne dupliquez pas les contrats générés depuis le code (`nelmio:apidoc:dump`,
  `/problems`, Pact, `phparkitect.php`, `config/reference.php`).
- Mettez à jour la documentation concernée dans la même PR que tout changement
  de comportement, contrat, invariant ou exploitation, ou justifiez
  `no-doc-needed`. Vérifiez avec `castor docs:check`.
- Ne supprimez jamais une page existante : marquez-la comme dépréciée avec un
  lien vers son remplacement.

## Code et rédaction

- Limitez le diff strictement à la tâche : aucun renommage, reformatage ou
  refactoring sans rapport. Corrigez un bug en écrivant d'abord un test en échec.
- Commentez uniquement ce que le code ne dit pas (contrainte métier, référence
  de spécification ou issue upstream). Si un paquet pose problème, vérifiez le
  bug, appliquez un contournement minimal lié à l'issue upstream et demandez
  validation avant toute publication externe.
- Rédigez commentaires, commits et docs en français simple et factuel : une
  idée par phrase, pas de jugements de valeur (« robuste », « transparent »,
  « puissant », « simplement »), pas de points d'exclamation, pas d'émojis, pas
  de tirets cadratins.
- Messages de commit au format Conventional Commits (`feat(...)`, `fix(...)`,
  `refactor(...)`, `test(...)`, `docs(...)`, `chore(...)`).

## Diagnostic et inspection

Privilégiez les outils mesurés sur l'application plutôt que l'inférence manuelle :

- `castor sf debug:autowiring <mot>`, `debug:autoconfiguration <mot>`,
  `debug:config <cle>`, `debug:router`, `debug:container --tag=<tag>`,
  `debug:messenger`, `lint:container`, `lint:yaml config/`.
- Outils custom AI Mate en lecture seule (`castor mate tools:call <outil> --format=json`) :
  `architecture-overview`, `architecture-rules`, `cqrs-catalog`,
  `ports-and-adapters`, `problem-catalog`.
- En cas de doute sur une API Symfony, vérifiez `api/vendor/symfony/<pkg>/CHANGELOG.md`
  et le code source dans `api/vendor/`.

<!-- BEGIN AI_MATE_INSTRUCTIONS -->
AI Mate: project diagnostic tools, exposed through the `castor mate` CLI.

- Provenance: this block is generated by `castor mate discover`. The tooling is a regular dev dependency of this project, verifiable in `composer.json` (`symfony/ai-mate`); the binary lives at `vendor/bin/mate`.
- Invocation: always run Mate as `castor mate`; another interpreter reports on a runtime that is not this application's, and Mate refuses to start under one.
- The tools report measured facts about the running application; prefer them over inferring the same information from reading code. They are described in `mate/AGENT_INSTRUCTIONS.md`.
- Discover the tool surface with `castor mate tools:list`, inspect parameters with `tools:inspect <tool>`, and run a tool with `tools:call <tool> --<param>=<value>` (add `--format=json` for machine-readable output).
- Installed extensions: symfony/ai-mate, symfony/ai-monolog-mate-extension, symfony/ai-symfony-mate-extension.
<!-- END AI_MATE_INSTRUCTIONS -->
