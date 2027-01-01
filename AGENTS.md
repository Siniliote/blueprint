# AGENTS.md

Ceci est une application Symfony hébergée dans le sous-dossier `api/` (monté
sur `/app` dans le conteneur Docker `php`). `api/composer.json` indique les
versions de Symfony et de PHP. `api/symfony.lock` liste les recettes exécutées.
Vérifiez ces deux fichiers avant de supposer qu'un paquet est installé.

Les chemins internes Symfony (`src/`, `config/`, `tests/`, `bin/`, `scripts/`,
`mate/`) correspondent sur l'hôte à `api/src/`, `api/config/`, `api/tests/`,
`api/bin/`, `api/scripts/` et `api/mate/`. Les tâches Castor (`.castor/`)
s'exécutent depuis la racine du dépôt et traduisent automatiquement les appels
dans le conteneur `/app`.

## Contexte projet et métier

- Lire `docs/PROJECT.md` avant d'interagir avec les outils externes (GitHub Issues,
  collections API Bruno, documentation externe), de chercher les responsables
  d'équipe ou de vérifier les permissions des agents.
- Lire `docs/CONTEXT.md` (et les fichiers pertinents dans `docs/domain/`) avant
  d'interpréter des issues, rédiger des plans d'implémentation, modéliser la
  logique métier ou rédiger de la documentation fonctionnelle.

## Installation de paquets

Avant d'écrire du code d'infrastructure ou d'ajouter une bibliothèque tierce,
vérifiez si un composant Symfony répond au besoin : Lock, Cache, HttpClient,
Mailer, Messenger, Scheduler, RateLimiter, Workflow...

Politique de dépendances Composer :

- Toute modification de dépendances Composer (`composer require`,
  `composer update`, `composer remove`) est soumise à validation humaine
  préalable, y compris pour un composant Symfony officiel
  (`symfony/security-bundle`, `symfony/rate-limiter`, etc.), sauf autorisation
  explicite dans la demande utilisateur ou dans le prompt `/swarm`.
- Lorsqu'un paquet manque pour répondre au besoin, listez le paquet requis et
  demandez validation avant de modifier `composer.json` ou `composer.lock`.

## Configuration

- Depuis Symfony 8.2, chaque composant est configuré sous sa propre clé racine :
  `messenger:`, `cache:`, `mailer:`, `validation:`... et non plus sous
  `framework:` comme dans les versions précédentes.
- `config/reference.php` décrit chaque option des bundles installés, et
  `config/schema.json` contient leur schéma JSON, utilisé par les éditeurs et
  vérifié par `lint:yaml` lorsque `opis/json-schema` est installé. Les deux sont
  régénérés lors de la reconstruction du conteneur en mode debug. Lisez-les au
  lieu de deviner une option.
- Préférez les attributs aux fichiers de configuration : `#[Route]`,
  `#[IsGranted]`, `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`,
  `#[Autowire]`, `#[Target]`... Les services sont autowirés et autoconfigurés ;
  une définition de service en YAML reste le dernier recours.
- Dans `config/services.yaml`, évitez les exclusions manuelles par fichier pour
  les Bounded Contexts : utilisez des globs par sous-namespace (par exemple
  `../src/*/Domain/Security/{*Scope,*Node,*ResourceContext}.php`) afin que
  plusieurs Bounded Contexts puissent évoluer en parallèle sans modifier ce
  fichier.
- Mappez les données de requête avec `#[MapRequestPayload]` et
  `#[MapQueryString]` sur les arguments d'une action. Ces attributs
  désérialisent et valident les données, contrairement à `json_decode()`.
- `.env` est commité et contient uniquement des valeurs par défaut. Les secrets
  vont dans `.env.local`, ignoré par git, ou dans le coffre
  (`bin/console secrets:set`).

## Exécution de l'application

- Si `compose.yaml` exécute des services (base de données, mailer...), lancez
  les commandes via le CLI Symfony : `symfony console ...`,
  `symfony php bin/phpunit`. Le CLI expose les variables d'environnement des
  conteneurs actifs, ce que `bin/console` seul ne voit pas. `symfony serve -d`
  démarre un serveur web.
- Il est inutile de vider le cache en dev : le kernel reconstruit ce qui a
  changé.
- En cas d'erreur, lisez `var/log/dev.log` et le profiler (`/_profiler` liste
  les dernières requêtes) avant de modifier le code.
- Les makers (`bin/console make:*`) demandent les arguments manquants, et un
  shell non interactif attend indéfiniment. Passez tous les arguments avec
  `--no-interaction`.

## Worktrees Git et Docker

Ce projet gère l'isolation Docker des worktrees git via des tâches Castor
définies dans `.castor/worktree.php` et `.castor/utils.php`.

- Effectuez toujours chaque tâche de développement sur une nouvelle branche dans
  un worktree git dédié créé avec `castor wt:create <branch>`. Ne modifiez
  jamais de fichiers et ne développez jamais directement sur `main` dans l'arbre
  de travail principal afin d'éviter les conflits avec le travail en parallèle.
- Créez un nouveau worktree avec `castor wt:create <branch>` au lieu d'un simple
  `git worktree add`. Cette commande crée le worktree dans `.worktrees/<branch>`,
  alloue un `COMPOSE_PROJECT_NAME` unique ainsi que des ports libres (`HTTP_PORT`,
  `HTTPS_PORT`, `HTTP3_PORT`, `PROVIDER_MOCK_PORT` et `EXTERNAL_BC_MOCK_PORT`)
  dans `.env.worktree`, génère `compose.worktree.yaml`, démarre la stack Docker
  isolée et prépare la base de données de test.
- Si un worktree existe déjà sans `.env.worktree` ou `compose.worktree.yaml`,
  exécutez `castor wt:init` à l'intérieur du worktree avant de démarrer les
  conteneurs.
- À l'intérieur d'un worktree, exécutez les commandes Docker, WireMock, Symfony
  et QA via Castor (`castor up`, `castor down`, `castor mock:up`,
  `castor mock:down`, `castor console`, `castor phpunit`, `castor qa`) plutôt
  qu'avec `docker compose` directement. Castor charge `.env.worktree`
  automatiquement afin de cibler uniquement les conteneurs du worktree.
- Supprimez un worktree terminé avec `castor wt:remove <target>` afin que ses
  conteneurs Docker, volumes et fichiers générés soient nettoyés en même temps
  que le worktree git.
- Utilisez `castor wt:list` pour inspecter les worktrees actifs, leur nom de
  projet Compose, les ports attribués et l'état des conteneurs.

## Mode /swarm

Les règles ci-dessous s'appliquent aux sessions multi-agents `/swarm` (détails
opérationnels, choix du mode `workspace` et modèles de briefs dans
`.agents/skills/symfony-orchestrator/references/workflow.md` ; historique des
retours d'expérience dans `docs/swarm.md`) :

- **Worktree obligatoire avant écriture** : privilégiez en priorité les
  worktrees Git et Docker via `castor wt:create <branch>` avant de lancer des
  workers d'écriture, puis transmettez le chemin du worktree dans le brief de
  chaque worker (ou initialisez un workspace isolé `share`/`branch` avec
  `castor wt:init` si nécessaire).
- **Commits atomiques et intégration** : chaque worker d'écriture crée ses
  propres commits atomiques au format Conventional Commits sur son périmètre ;
  lors de l'intégration finale, le coordinateur préserve cet historique sans
  squash (`git rebase`, `git cherry-pick` ou `git merge --no-ff`), conformément
  à `.agents/rules/git-strategy.md`.
- **Couplage aux skills** : chaque brief de Bee référence explicitement le skill
  correspondant dans `.agents/skills/` (`symfony-architect`,
  `symfony-developer`, `symfony-tests`, `symfony-docs`, `symfony-qa`,
  `symfony-reviewer`) et demande de poster `@coordinator [done]` en fin de
  tâche.
- **Une `@mention` d'action par message** : pour éviter qu'un worker reste en
  attente sur un message combiné, envoyer un `post_message` dédié par worker
  adressé (en parallèle dans le même tour si plusieurs workers sont sollicités).
- **Contrôle des contrats inter-vagues** : avant de lancer la vague 2, le
  coordinateur vérifie brièvement les ports critiques publiés en fin de vague 1
  (notamment les critères de sécurité SQL et les contrats de Value Objects).
- **Binôme `verifier` et `code-reviewer` en lecture seule** :
  - prévoir un `verifier` en lecture seule qui détient l'exécution des portes
    QA globales (`castor qa:fast --no-fix --compact` en itération rapide,
    `castor qa` avant merge) et applique une checklist d'invariants numérotée
    incluant `castor sf debug:container --tag=<tag>` pour tout nouveau tag ou
    `_instanceof` ainsi que le contrôle fail-closed des entrées mal formées ;
  - pour les fonctionnalités multi-couches, compléter par un `code-reviewer` en
    lecture seule contrôlant notamment les cas limites Unicode et longueurs de
    colonnes SQL, la réinitialisation des services stateful (`ResetInterface`
    en mode worker FrankenPHP) et les branches mortes ou angles morts exposés à
    Infection (`MBString`, fuseaux horaires UTC).
- **Séparation QA des workers d'écriture** : interdire les boucles de
  `castor qa:fast` complet dans les workers d'écriture (`symfony-developer`,
  `symfony-tests`, workers `/swarm`). Chaque worker d'écriture regroupe ses
  vérifications par lot cohérent (avant chaque commit atomique) avec
  `castor qa:changed` et
  `castor test -- --no-progress --colors=never <dossier>` (ou
  `--filter=<TestName>`), sans enchaîner `castor cs` en vérification sèche
  suivi de `castor cs-fix`.
- **Séquencement de `docs`** : lancer le worker `docs` après les workers de
  code lorsque les noms exacts de classes, routes ou DTOs ne sont pas déjà
  figés classe par classe dans un ADR.
- **Découpage sans collision** : ne jamais faire éditer le même fichier en
  parallèle par deux workers ; garder l'essaim compact. Utiliser des globs par
  sous-namespace dans `config/services.yaml` afin d'éviter toute convergence
  entre Bounded Contexts sur ce fichier.
- **Renouvellement des workers par tranche empilée** : sur un chantier découpé
  en plusieurs branches empilées, supprimer (`swarm(action="kill")`) les
  workers d'écriture et de QA après validation de la tranche courante, puis
  créer des workers neufs pour la tranche suivante dans le même worktree Docker
  avec un brief court référençant les commits et contrats déjà posés.
- **Bascule de modèle nominative uniquement** : ne jamais appeler
  `swarm(action="model", name="all")`, qui réveille les workers inactifs et
  invalide leur cache prompt. Ne basculer que le ou les workers effectivement
  sollicités (garde-fou appliqué par `.agents/hooks.json`).
- **Coordinateur fin et budget de contexte** : ne pas lire les fichiers de
  référence volumineux (`docs/domain/*.md`, `phparkitect.php`,
  `.castor/worktree.php`) dans le coordinateur ; déléguer ces lectures aux
  workers propriétaires. Filtrer les sorties JSON GitHub (`--jq`) et lire
  `build/qa/summary.json` plutôt que `build/qa/report.json`. Utiliser
  `/compact` entre deux tranches lorsque le contexte du coordinateur dépasse
  150 000 tokens.
- **Format compact sur le board** : rédiger les échanges internes `post_message`
  en format structuré et télégraphique (puces, chemins de fichiers, signatures
  publiques, commandes exécutées, statuts et blocages, sans narration). Ce
  format s'applique uniquement au board `/swarm` : les commits, la
  documentation, les commentaires GitHub et le rapport HTML conservent la
  rédaction française complète définie dans la section `Rédaction`.

## Structure et sous-namespaces par couche

Dans chaque Bounded Context (`api/src/<Context>/`), respectez les sous-namespaces
suivants afin que plusieurs agents produisent une arborescence homogène sans
se consulter :

- `Domain/` : `Entity/`, `Event/`, `Exception/`, `Listing/`, `Repository/`,
  `Service/`, `ValueObject/` (`Aggregate/`, `Pagination/` et `Security/` dans
  `src/Shared/Domain/`).
- `Application/` : `Command/`, `Query/`, `DTO/`, `Listing/` (`Bus/`,
  `DataLoader/` et `Pagination/` dans `src/Shared/Application/`).
- `Infrastructure/` : `Persistence/Doctrine/` (et `Persistence/Doctrine/Listing/`
  pour les finders ou filtres dédiés), `Id/`, `Problem/`, `Resolver/`,
  `Validation/` (`Bus/Messenger/`, `Doctrine/`, `Http/EventListener/` et
  `Security/` dans `src/Shared/Infrastructure/`).
- `UserInterface/` : `Http/Controller/`, `Http/Payload/` (`OpenApi/` dans
  `src/Shared/UserInterface/`).

## Tests

`symfony/test-pack` fournit PHPUnit et `brianium/paratest` exécute la
`Project Test Suite` en parallèle : lancez `castor test` (ou
`vendor/bin/paratest`). Utilisez `php bin/phpunit` pour cibler un fichier PHP
unique, les tests de contrat Pact et Infection. Étendez
`WebTestCase` pour tester les requêtes HTTP et `KernelTestCase` pour tester les
services. Ces helpers remplacent beaucoup de code de mise en place :

- `$client->loginUser($user)` au lieu de soumettre un formulaire de connexion ;
- `MessengerAssertionsTrait` : un message envoyé sur un transport asynchrone
  n'est pas traité pendant un test. Appelez `consumeQueuedMessages()` et
  vérifiez ce que le handler a fait (par exemple l'email envoyé), sinon le
  handler reste non testé ;
- `#[UseRecord]` pour enregistrer des échanges HTTP une fois et les rejouer au
  lieu d'appeler de vraies API ;
- `ClockSensitiveTrait::mockTime()` pour contrôler le temps.

Exécution parallèle avec ParaTest :

- `scripts/prepare-test-databases.sh` (options `--processes=<1..32>`,
  `--skip-migrate`, `--no-warmup`) crée et migre `app_test` une seule fois,
  clone `app_test1..app_test<N>` avec `CREATE DATABASE ... TEMPLATE app_test`
  puis exécute `cache:warmup --env=test`. Le nombre de processus par défaut est
  `PARATEST_PROCESSES`, sinon `min(nproc, 4)`. `castor wt:create` appelle ce
  script.
- En environnement `test`, chaque worker lit `TEST_TOKEN` : la base
  (`dbname_suffix` dans `config/packages/doctrine.yaml`), le pool de cache
  (`config/packages/cache.yaml`) et le composant Lock en mémoire
  (`config/packages/lock.yaml`) sont isolés par worker. Un test ne doit pas
  partager d'état global entre workers (fichier, verrou, base).
- `vendor/bin/paratest` exécute uniquement la `Project Test Suite` (`castor test`,
  `castor qa:fast`, `castor qa`, CI). `bin/phpunit` reste utilisé pour un
  fichier unique (`castor test -- tests/Unit/...`), les suites Pact
  (`contract-consumer`, `contract-provider`) et Infection (`infection.json5`).
- ParaTest utilise des classes `@internal` de PHPUnit : montez `phpunit/*` et
  `brianium/paratest` ensemble (groupe Dependabot `phpunit-paratest` dans
  `.github/dependabot.yaml`).

## Boucles QA

Toutes les tâches Castor de QA et de contrats Pact s'exécutent avec
`XDEBUG_MODE=off` (Xdebug reste disponible hors tâches QA pour le débogage
interactif). La collecte de couverture utilise PCOV (dormant par défaut dans
`frankenphp_dev`, activé à la demande via
`php -d pcov.enabled=1 -d pcov.directory=/app/src`).

Séparez strictement les commandes QA par rôle et par étape :

- **Boucle incrémentale des workers d'écriture (`symfony-developer`,
  `symfony-tests`, workers `/swarm`)** :
  regroupez les vérifications par lot cohérent avant chaque commit atomique, et
  non après chaque micro-modification de fichier. Exécutez `castor qa:changed`
  (alias `castor qa-changed`, options `--base=<ref>` et `--no-fix`) pour
  formater puis analyser uniquement les fichiers PHP modifiés ou non suivis
  (`php-cs-fixer fix --path-mode=intersection --show-progress=none` puis
  `phpstan analyse --no-progress --error-format=raw` sur le périmètre
  `phpstan.dist.neon`, silencieux sur succès et `fail-fast` sur échec),
  complété par `castor test -- --no-progress --colors=never <dossier>` (ou
  `--filter=<TestName>`).
  - Interdiction explicite de lancer `castor qa:fast` complet dans un worker
    d'écriture.
  - Interdiction d'enchaîner `castor cs` en vérification sèche suivi de
    `castor cs-fix` : lancez `castor qa:changed` ou `castor cs-fix`
    directement.
  - Limitez `castor sf lint:container` aux changements touchant `config/` ou
    les attributs d'injection de dépendances, et limitez
    `castor sf doctrine:schema:validate --skip-sync` aux changements touchant
    les entités ou migrations Doctrine.
- **Porte rapide globale (réservée au `verifier` et à `symfony-qa`)** :
  exécutez `castor qa:fast --no-fix --compact` (alias `castor qa-fast`, options
  `--no-fix`, `--no-test`, `--no-docs`, `--compact`). La tâche exécute
  `php-cs-fixer fix` de manière synchrone (si `--no-fix` n'est pas passé), puis
  un `cache:warmup` préalable, puis les vérifications en lecture seule en
  parallèle via `Castor\parallel()` (`php-cs-fixer check` si `--no-fix`,
  `phpstan` avec `--error-format=raw`, `phparkitect`, les 5 contrôles de
  `scripts/qa-lint.sh` incluant `nelmio:apidoc:dump` et
  `doctrine:schema:validate --skip-sync`, et les contrôles documentaires
  `markdownlint-cli2` et `lychee`), avant `vendor/bin/paratest` (`--no-progress
  --colors=never` sans couverture PCOV, sur le nombre de processus de
  `scripts/prepare-test-databases.sh`). En mode `--compact`, elle affiche une
  ligne `PASS ...` sur succès et s'arrête avant PHPUnit si un ou plusieurs
  outils échouent, avec la sortie complète sans ANSI des seuls outils fautifs.
  `symfony-qa` peut aussi exécuter `castor qa:fast --compact` (sans `--no-fix`)
  lorsqu'une passe de correction mécanique de formatage est attendue.
- **Boucle CI complète (réservée au `verifier` et à `symfony-qa` avant un
  merge, une release ou sur demande explicite)** :
  exécutez `castor qa` (alias `castor qa-ci`). Après un `cache:warmup`
  préalable, cette commande exécute en parallèle les vérifications statiques,
  `scripts/qa-lint.sh` (5 contrôles) et la documentation (3 contrôles), puis ajoute
  la couverture PCOV via ParaTest (partagée dans `build/qa/infection-coverage/`
  avec Infection), les tests de contrat Pact consumer et provider, les tests de
  mutation Infection et la génération des rapports QA HTML/JSON
  (`build/qa/summary.json`). Sous ParaTest, PCOV s'active sur le processus
  parent (`-d pcov.enabled=1 -d pcov.directory=/app/src`) et sur les workers
  enfants (`--passthru-php`).
- Pour cibler les tests de mutation sur les lignes modifiées d'une branche sans
  relancer toute la suite, utilisez `castor infection --diff` (traduit en
  `--git-diff-lines` avec couverture PCOV).
- Ne lancez pas les vérifications lentes ou lourdes (`castor infection`,
  `composer-unused`, `composer audit`, couverture PCOV, Pact ou la suite
  complète `castor qa`) après chaque petite modification. Exécutez-les
  uniquement à la fin d'une fonctionnalité ou sur demande explicite.

## Documentation (Docs-as-Code)

La documentation suit l'approche Docs-as-Code définie dans
`docs/adr/0005-documentation-continue-docs-as-code.md` et configurée dans
`docs/PROJECT.md` (Section 5) :

- `docs/adr/` : décisions d'architecture (gabarit `docs/adr/_template.md`).
- `docs/domain/` : documentation de référence par Bounded Context, indexée par
  `docs/CONTEXT.md` (gabarit `docs/domain/_template.md`).
- `docs/features/` : spécifications fonctionnelles transverses ou
  multi-contextes (gabarit `docs/features/_template.md`).
- `docs/ops/` : runbooks d'exploitation production (gabarit
  `docs/ops/_template.md`).
- Ne dupliquez pas les contrats générés depuis le code (`nelmio:apidoc:dump`,
  `/problems`, Pact, `phparkitect.php`, `config/reference.php`).
- Mettez à jour la documentation concernée dans la même PR que tout changement
  de comportement, contrat, invariant ou configuration d'exploitation, ou
  justifiez explicitement `no-doc-needed`.
- Vérifiez la documentation avec `castor docs:check` (inclus dans
  `castor qa:fast`).
- Ne supprimez jamais une page existante : marquez les pages obsolètes comme
  dépréciées avec un lien vers leur remplacement.

## Rédaction

Ces règles s'appliquent aux commentaires, messages de commit, documentations et
à tout texte écrit pour l'équipe :

- Rédigez en français simple et factuel. Écrivez une idée par phrase et utilisez
  des verbes courants. Répétez le nom plutôt que d'utiliser un pronom qui oblige
  le lecteur à revenir en arrière.
- Énoncez des faits, pas des jugements de valeur. Évitez les mots comme
  « robuste », « transparent », « puissant » ou « simplement », ainsi que les
  points d'exclamation et les émojis.
- Commencez par ce qui change pour le lecteur, puis expliquez pourquoi. Ne
  répétez pas ce que le code ou le diff montre déjà.
- Utilisez des virgules, deux-points et parenthèses, pas de tirets cadratins.
- Un message de commit suit obligatoirement le format Conventional Commits
  (`feat(...)`, `fix(...)`, `refactor(...)`, `test(...)`, `docs(...)`,
  `chore(...)`), avec une ligne décrivant ce qui change et, si nécessaire, une
  ou deux phrases expliquant pourquoi.

## Code

- Écrivez un commentaire uniquement pour ce que le code ne peut pas dire : une
  raison, une référence à une spécification ou une contrainte non évidente. Ne
  paraphrasez pas le code.
- Ne définissez pas une option à sa valeur par défaut. `config/reference.php`
  indique les valeurs par défaut.
- Corrigez un bug en écrivant d'abord un test qui le reproduit.
- Limitez le diff à ce que demande la tâche : aucun renommage, reformatage ou
  refactoring sans rapport.

## Lorsqu'un paquet pose problème

Ces règles s'appliquent aux bugs, fonctionnalités manquantes, chemins lents et
API qui imposent du code répétitif, dans Symfony ou dans tout autre paquet :

- Avant d'écrire un contournement, vérifiez que le problème est réel.
  Reproduisez-le en quelques lignes, comparez la version installée avec la
  dernière release et cherchez dans les issues et pull requests du projet.
- Pour un problème de performance, mesurez-le d'abord avec le profiler ou un
  benchmark, et conservez les chiffres.
- Gardez le contournement minimal. Liez le contournement à l'issue ou à la pull
  request upstream dans un commentaire afin qu'il puisse être supprimé après le
  correctif.
- Proposez de le signaler en amont. Rédigez l'issue avec la reproduction ou les
  mesures, ou une pull request avec un test lorsque le correctif est clair.
  Demandez avant de publier quoi que ce soit, car cela est publié au nom de la
  personne pour laquelle vous travaillez.
- Signalez les failles de sécurité en privé, conformément à la politique de
  sécurité du projet, jamais dans une issue publique. Pour Symfony, voir
  https://symfony.com/doc/current/contributing/code/security.html.

## Vérification et recherche

Les API de Symfony évoluent entre les versions, et ce dont vous vous souvenez
peut être obsolète. L'application peut vous indiquer ce qui existe :

- `bin/console debug:autowiring <keyword>` : les services que vous pouvez
  injecter par type ;
- `bin/console debug:autoconfiguration <keyword>` : les attributs et interfaces
  qui font d'une classe une commande, un listener, un voter, un message
  handler... ;
- `bin/console debug:config <root key>` : la configuration résolue ;
- `bin/console debug:router`, `debug:container --env-vars`, `debug:messenger`,
  `debug:event-dispatcher`... ;
- `bin/console lint:container`, `lint:yaml config/`, `lint:twig templates/` :
  pour détecter les erreurs avant l'exécution ;
- `vendor/symfony/<package>/CHANGELOG.md` : ce que chaque version a ajouté,
  déprécié ou supprimé. Lisez les sections des versions récentes avant
  d'utiliser un composant ;
- le code source et les docblocks dans `vendor/` ;
- https://symfony.com/doc/current/, adapté à la version de `composer.json`
  lorsqu'elle diffère.

<!-- BEGIN AI_MATE_INSTRUCTIONS -->
AI Mate: project diagnostic tools, exposed through the `castor mate` CLI.

- Provenance: this block is generated by `castor mate discover`. The tooling is a regular dev dependency of this project, verifiable in `composer.json` (`symfony/ai-mate`); the binary lives at `vendor/bin/mate`.
- Invocation: always run Mate as `castor mate`; another interpreter reports on a runtime that is not this application's, and Mate refuses to start under one.
- The tools report measured facts about the running application; prefer them over inferring the same information from reading code. They are described in `mate/AGENT_INSTRUCTIONS.md`.
- Discover the tool surface with `castor mate tools:list`, inspect parameters with `tools:inspect <tool>`, and run a tool with `tools:call <tool> --<param>=<value>` (add `--format=json` for machine-readable output).
- Installed extensions: symfony/ai-mate, symfony/ai-monolog-mate-extension, symfony/ai-symfony-mate-extension.
<!-- END AI_MATE_INSTRUCTIONS -->
