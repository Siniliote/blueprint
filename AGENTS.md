# AGENTS.md

Ceci est une application Symfony. `composer.json` indique les versions de Symfony
et de PHP. `symfony.lock` liste les recettes exécutées. Vérifiez ces deux
fichiers avant de supposer qu'un paquet est installé.

## Contexte projet et métier

- Lire `PROJECT.md` avant d'interagir avec les outils externes (GitHub Issues,
  collections API Bruno, documentation externe), de chercher les responsables
  d'équipe ou de vérifier les permissions des agents.
- Lire `CONTEXT.md` (et les fichiers pertinents dans `docs/domain/`) avant
  d'interpréter des issues, rédiger des plans d'implémentation, modéliser la
  logique métier ou rédiger de la documentation fonctionnelle.

## Installation de paquets

Avant d'écrire du code d'infrastructure ou d'ajouter une bibliothèque tierce,
vérifiez si un composant Symfony répond au besoin : Lock, Cache, HttpClient,
Mailer, Messenger, Scheduler, RateLimiter, Workflow...

Politique de dépendances Composer :

- Tout ajout de paquet Composer (`composer require`) est soumis à validation
  humaine préalable, y compris pour un composant Symfony officiel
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

Les règles ci-dessous complètent le guide `docs/swarm.md` pour les sessions
multi-agents `/swarm` :

- **Worktree obligatoire avant écriture** : avant de lancer des workers
  d'écriture, le coordinateur (ou un worker d'initialisation dédié) crée la
  branche et le worktree via `castor wt:create <branch>`, puis indique dans le
  brief de chaque worker le chemin du worktree dans lequel travailler.
- **Choix du mode `workspace`** :
  - `workspace: "inherit"` (partagé) : à privilégier pour les tâches Symfony
    qui dépendent de `vendor/` ou de la pile Docker/PostgreSQL partagée. Le
    coordinateur impose alors un découpage strict par fichiers ou dossiers sans
    chevauchement entre workers.
  - `workspace: "share"` ou `"branch"` (isolé par worker) : à privilégier pour
    des chantiers indépendants susceptibles de toucher des fichiers communs
    (par exemple des refontes parallèles de plusieurs Bounded Contexts). Prévoir
    une étape d'intégration/merge avant de supprimer (`kill`) les workers.
- **Couplage des Bees aux skills du projet** : chaque brief de worker référence
  explicitement le skill correspondant dans `.agents/skills/` :
  - Conception et découpage : `symfony-architect`
  - Implémentation PHP, Symfony et Doctrine : `symfony-developer`
  - Tests PHPUnit, Pact, WireMock et Infection : `symfony-tests`
  - Documentation Docs-as-Code : `symfony-docs`
  - Contrôle statique, linters et validation du schéma : `symfony-qa`
  - Audit d'architecture et d'invariants (lecture seule) : `symfony-reviewer`
- **Rôle `verifier` en lecture seule** : prévoir un `verifier` en lecture seule
  (ratio recommandé : 1 verifier pour 2 à 4 auteurs) qui rapporte les écarts au
  worker propriétaire. Préciser le niveau de QA attendu (`castor qa:fast --no-fix`
  en itération rapide, `castor qa` avant merge) et fournir une checklist
  d'invariants numérotée.
- **Essaim compact** : n'ajouter un worker que lorsqu'une pièce peut avancer en
  parallèle sans bloquer ni entrer en collision avec un autre worker.

## Structure et sous-namespaces par couche

Dans chaque Bounded Context (`src/<Context>/`), respectez les sous-namespaces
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

`symfony/test-pack` fournit PHPUnit : exécutez `php bin/phpunit`. Étendez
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

## Boucles QA

Séparez la boucle d'itération rapide de la boucle CI complète :

- **Boucle rapide (par défaut pendant le développement et les micro-modifications)** :
  exécutez `castor qa:fast` (alias `castor qa-fast`). Elle lance la correction
  automatique (`php-cs-fixer fix`) suivie des vérifications déterministes
  (`phpstan`, `phparkitect`, linters Symfony, validation du schéma Doctrine et
  `phpunit` sans couverture Xdebug). Utilisez `--no-fix` pour vérifier le
  formatage sans modifier les fichiers, ou `--no-test` pour ignorer PHPUnit.
  Pour un retour sur un seul fichier, lancez des commandes ciblées comme
  `castor phpstan` ou `castor test -- <path>`.
- **Boucle CI complète (avant un merge, une release ou sur demande explicite)** :
  exécutez `castor qa` (alias `castor qa-ci`). Elle ajoute la couverture Xdebug,
  les tests de contrat Pact consumer et provider, les tests de mutation
  Infection et la génération des rapports QA HTML/JSON.
- Ne lancez pas les vérifications lentes ou lourdes (`castor infection`,
  `composer-unused`, `composer audit`, couverture Xdebug, Pact ou la suite
  complète `castor qa`) après chaque petite modification. Exécutez-les
  uniquement à la fin d'une fonctionnalité ou sur demande explicite.

## Documentation (Docs-as-Code)

La documentation suit l'approche Docs-as-Code définie dans
`docs/adr/0005-documentation-continue-docs-as-code.md` et configurée dans
`PROJECT.md` (Section 5) :

- `docs/adr/` : décisions d'architecture (gabarit `docs/adr/_template.md`).
- `docs/domain/` : documentation de référence par Bounded Context, indexée par
  `CONTEXT.md` (gabarit `docs/domain/_template.md`).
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
- Un message de commit indique ce qui a changé en une ligne, plus une ou deux
  phrases lorsque la raison n'est pas évidente.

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
