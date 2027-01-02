# Outil de rapport QA

Le visualiseur de rapport QA est un outil de développement qui agrège les résultats de la suite qualité du projet et les expose via HTTP, aux côtés du schéma OpenAPI (`/api/doc.json`) et du catalogue des types d'erreurs (`/problems`).

Cet outil est enregistré uniquement dans les environnements `dev` et `test` via `#[When(env: 'dev')]` et `#[When(env: 'test')]` sur `QaReportController`. Il n'est ni chargé ni exposé en production. Tous les artefacts générés se trouvent dans `build/qa/`, ignoré par Git et exclu de l'image de production.

## Boucles QA disponibles

Le projet fournit trois boucles Castor adaptées au niveau de vérification requis :

1. `castor qa:changed` (alias `castor qa-changed`) : vérifie uniquement les fichiers PHP modifiés ou non suivis dans le worktree courant.
2. `castor qa:fast` (alias `castor qa-fast`) : exécute la boucle rapide sur l'ensemble du projet, en sortie standard ou en mode `--compact`.
3. `castor qa` (alias `castor qa-ci`) : exécute la suite CI complète et génère le rapport QA ainsi que ses artefacts dans `build/qa/`.

### Boucle incrémentale : `castor qa:changed`

`castor qa:changed` (alias `castor qa-changed`) cible uniquement les fichiers PHP modifiés, ajoutés, renommés ou non suivis présents sur disque dans le worktree courant (`git status --porcelain -z --untracked-files=all`). Les fichiers supprimés et le fichier `.castor.stub.php` régénéré par Castor sont ignorés.

Options disponibles :

- `--base=<ref>` : ajoute à la sélection les fichiers PHP modifiés, ajoutés, copiés ou renommés dans `<ref>...HEAD` (`git diff --name-only --diff-filter=ACMR -z <sha>...HEAD --`), puis déduplique et trie les chemins. La référence est validée et résolue en SHA de commit en refus par défaut via `git rev-parse --verify --quiet --end-of-options <ref>^{commit}` : une référence vide, invalide ou commençant par `-` échoue immédiatement avec le code de sortie `1`.
- `--no-fix` : exécute PHP-CS-Fixer en lecture seule (`check --diff`) sans modifier les fichiers.

La tâche fonctionne en mode silencieux sur succès (`quiet-on-pass`) et s'arrête au premier échec (`fail-fast`), sans séquences ANSI :

1. PHP-CS-Fixer (`fix --config=.php-cs-fixer.dist.php --path-mode=intersection --show-progress=none --no-ansi`, ou `check --diff` avec `--no-fix`). Le compteur affiché reflète le nombre réel de fichiers analysés après intersection avec le Finder de `.php-cs-fixer.dist.php`.
2. PHPStan (`analyse --no-progress --error-format=raw --no-ansi`), filtré sur le périmètre défini dans `phpstan.dist.neon` (`bin/`, `config/`, `mate/src/`, `public/`, `src/`, `tests/`, en excluant `config/reference.php`, `tests/bootstrap.php` et `tests/object-manager.php`). Lorsque aucun fichier modifié n'entre dans ce périmètre, PHPStan est ignoré et indiqué comme `phpstan skipped (0 files in scope)`.

Lorsque aucun fichier PHP modifié n'est détecté, la tâche affiche une ligne `SKIP` et retourne le code `0`.

```console
castor qa:changed
castor qa:changed --no-fix
castor qa:changed --base=main
```

Exemples réels de sorties :

```text
PASS cs 1 file (0.4s) | phpstan 1 file (2.8s)
PASS cs 0 files (0.5s) | phpstan skipped (0 files in scope)
SKIP qa:changed (no modified PHP files)
FAIL qa:changed (invalid --base ref: ref-inexistante)
```

### Linters regroupés : `scripts/qa-lint.sh` et `castor lint`

Le script `scripts/qa-lint.sh` constitue le point d'entrée unique des linters Symfony, OpenAPI et Doctrine. Il est appelé par `castor lint`, `castor qa:fast`, `castor qa` et le script CI `scripts/qa-static-ci.sh`.

`scripts/qa-lint.sh` positionne `XDEBUG_MODE=off` et exécute séquentiellement 5 contrôles sans s'arrêter au premier échec :

1. `lint:container` : `php bin/console lint:container`
2. `lint:yaml` : `php bin/console lint:yaml config/`
3. `lint:twig` : `php bin/console lint:twig templates/`
4. `openapi:dump` : `php bin/console nelmio:apidoc:dump --format=json`, suivi d'une validation JSON en PHP vérifiant que le document produit est un objet JSON valide
5. `doctrine:schema:validate` : `php bin/console doctrine:schema:validate --skip-sync`

Chaque contrôle est encadré par un en-tête `=== <label> (exit <code>) ===` qui permet à Castor de compter le nombre de vérifications réussies (`5/5`) et de restituer une sortie structurée. Le script retourne un code non nul dès qu'au moins un des 5 contrôles échoue.

### Vérifications documentaires : `castor docs:check`

`castor docs:check` (alias `castor docs-check`) exécute en parallèle via `Castor\parallel()` les deux contrôles documentaires rapides (`markdownlint-cli2` et `lychee --offline --no-progress --include-fragments`) avec capture silencieuse de leurs sorties.

Les résultats sont ensuite affichés dans un ordre déterministe (`docs:lint`, puis `docs:links`), suivis uniquement des sorties complètes des contrôles en échec, sans mélange de sorties.

### Boucle rapide : `castor qa:fast`

`castor qa:fast` (alias `castor qa-fast`) exécute la boucle rapide sur l'ensemble du projet avec `XDEBUG_MODE=off` selon un ordre déterministe :

1. Si `--no-fix` n'est pas passé, PHP-CS-Fixer (`fix`) s'exécute d'abord de manière synchrone pour éviter toute écriture concurrente sur les fichiers PHP.
2. `php bin/console cache:warmup` s'exécute de manière synchrone afin de préchauffer le cache Symfony `dev` avant le lancement concurrent des outils.
3. Les vérifications en lecture seule s'exécutent en parallèle via `Castor\parallel()` avec capture silencieuse, sans mélange de sorties :
   - PHP-CS-Fixer (`check --diff`, uniquement si `--no-fix` est passé) ;
   - PHPStan (`--no-progress`) ;
   - PHPArkitect (`check`) ;
   - les 5 contrôles de `scripts/qa-lint.sh` (`lint:container`, `lint:yaml`, `lint:twig`, `openapi:dump`, `doctrine:schema:validate --skip-sync`), résumés sur `5/5` ;
   - les 2 contrôles documentaires (`markdownlint-cli2` et `lychee --offline`, sans build MkDocs), résumés sur `2/2` (sauf si `--no-docs` est passé).
4. Les statuts sont restitués dans un ordre fixe (`cs` si `--no-fix`, `phpstan`, `arkitect`, `lint`, `docs`), suivis des sorties regroupées des seuls outils en échec.
5. Si les étapes précédentes réussissent et que `--no-test` n'est pas passé, PHPUnit s'exécute via ParaTest (voir [ParaTest (tests multi-processus)](#paratest-tests-multi-processus)) sans couverture PCOV, Pact ni Infection.

Options disponibles :

- `--no-fix` : vérifie PHP-CS-Fixer en lecture seule (`check --diff`) dans le lot parallèle, sans modifier les fichiers.
- `--no-test` : ignore l'exécution des tests (ParaTest).
- `--no-docs` : ignore `markdownlint-cli2` et `lychee`.
- `--compact` : active le mode silencieux sur succès (`quiet-on-pass`) et la sortie compacte sans séquences ANSI.

```console
castor qa:fast
castor qa:fast --no-fix --compact
castor qa:fast --compact --no-docs --no-test
```

En mode `--compact`, Castor supprime les bannières intermédiaires et nettoie les séquences ANSI (CSI et OSC) :

- PHP-CS-Fixer s'exécute avec `--show-progress=none --no-ansi`, PHPStan avec `--no-progress --error-format=raw --no-ansi`, PHPArkitect avec `--no-ansi`, les 5 linters via `scripts/qa-lint.sh`, et ParaTest avec `--no-progress --colors=never`.
- Sur succès, la sortie se résume à une seule ligne `PASS ...` incluant les compteurs `lint 5/5` et `docs 2/2`.
- Sur échec d'une étape synchrone (`cs-fix`, `cache:warmup` ou `phpunit`) ou d'un ou plusieurs outils du lot parallèle, Castor affiche pour chaque outil fautif `FAIL <outil> (<durée>s, exit <code>)` suivi de sa sortie complète nettoyée sans ANSI, n'exécute pas PHPUnit si le lot parallèle a échoué, et retourne un code de sortie non nul.

Exemples réels de sorties en mode `--compact` :

```text
PASS cs (0.7s) | phpstan (1.4s) | arkitect (0.7s) | lint 5/5 (1.8s) | docs 2/2 (2.9s) | phpunit 549/549 (10.5s)
```

Exemple en cas d'échec PHPStan :

```text
FAIL phpstan (3.8s, exit 1)
<sortie complète sans ANSI de PHPStan au format raw>
```

## Générer le rapport

Exécutez la suite QA complète avec Castor :

```console
castor qa
```

Par défaut, `castor qa` commence par un `php bin/console cache:warmup` préalable, puis exécute toutes les vérifications même si un outil échoue en cours de route, et retourne un code de sortie non nul lorsqu'au moins un outil échoue. Les étapes 1 à 5 s'exécutent en parallèle via `Castor\parallel()` avec capture silencieuse, puis leurs résultats et sorties d'erreur sont restitués dans l'ordre fixe ci-dessous sans mélange de sorties :

1. PHP-CS-Fixer (`check --diff`)
2. PHPStan (`analyse --no-progress`)
3. PHPArkitect (`check`)
4. Linters regroupés via `scripts/qa-lint.sh` (`lint:container`, `lint:yaml`, `lint:twig`, `openapi:dump` avec validation JSON, `doctrine:schema:validate --skip-sync`), enregistrés avec une métrique `lint` sur `5/5`
5. Documentation (`markdownlint-cli2`, `lychee --offline` et build strict MkDocs Material dans `build/docs/`), exécutés en parallèle et agrégés dans l'entrée `docs` avec une métrique sur `3/3`
6. ParaTest avec couverture PCOV (JUnit XML, Clover XML, HTML et couverture XML partagée dans `build/qa/infection-coverage/`, voir [ParaTest (tests multi-processus)](#paratest-tests-multi-processus))
7. Tests de contrat Pact (`contract-consumer` et `contract-provider`) avec sorties JUnit XML (`XDEBUG_MODE=off`, y compris sur le serveur HTTP temporaire `php -S`)
8. Tests de mutation Infection avec sorties HTML et résumé JSON, réutilisant la couverture XML générée par ParaTest (`--coverage=build/qa/infection-coverage`, avec `--skip-initial-tests` lorsque PHPUnit a réussi)

Vous pouvez ignorer la couverture, Pact, Infection ou la documentation lorsque vous avez besoin d'une boucle de retour plus rapide. Les outils ignorés sont enregistrés dans le rapport avec le statut `skipped` afin de rester visibles dans le tableau de bord sans faire échouer la suite :

```console
castor qa --no-infection
castor qa --no-coverage --no-infection --no-pact --no-docs
```

Lorsque `--no-coverage` est passé sans `--no-infection`, Infection ignore tout répertoire `build/qa/infection-coverage/` résiduel et collecte sa propre couverture initiale avec PCOV via `--initial-tests-php-options="-d pcov.enabled=1 -d pcov.directory=/app/src"`.

### Tests de mutation ciblés : `castor infection`

La tâche `castor infection` exécute Infection avec `XDEBUG_MODE=off` et transmet par défaut `--initial-tests-php-options="-d pcov.enabled=1 -d pcov.directory=/app/src"`, sauf si `--coverage` ou `--initial-tests-php-options` est déjà fourni.

L'option `--diff` est traduite en `--git-diff-lines` afin de muter uniquement les lignes modifiées dans le diff Git courant. Toutes les autres options d'Infection sont transmises telles quelles :

```console
castor infection
castor infection --diff
castor infection --diff --git-diff-base=main
```

## ParaTest (tests multi-processus)

`brianium/paratest` (`^7.31`, `require-dev`) exécute la `Project Test Suite` sur plusieurs processus.

- **Périmètre** : `vendor/bin/paratest` est utilisé par `castor test`, `castor qa:fast`, `castor qa` et le job `tests` de `.github/workflows/ci.yaml`. `bin/phpunit` reste utilisé pour un fichier PHP unique (`castor test -- tests/Unit/...`), les tests de contrat Pact (`contract-consumer`, `contract-provider`) et Infection (`infection.json5`).
- **Bases de données** : `scripts/prepare-test-databases.sh` (options `--processes=<1..32>`, `--skip-migrate`, `--no-warmup`) crée et migre `app_test` une seule fois, termine les connexions actives, clone `app_test1..app_test<N>` avec `CREATE DATABASE ... TEMPLATE app_test` (helper `scripts/clone-test-databases.php`, extension `pdo_pgsql`), puis exécute `cache:warmup --env=test`. Le nombre de processus par défaut vaut `PARATEST_PROCESSES`, sinon `min(nproc, 4)`. En CI, le job exécute ce script puis `vendor/bin/paratest --processes=auto --max-processes=4`.
- **Isolation par worker** : en environnement `test`, la variable `TEST_TOKEN` fournie par ParaTest suffixe le nom de la base (`dbname_suffix` dans `config/packages/doctrine.yaml`) et le répertoire des pools de cache (`config/packages/cache.yaml`). Le composant Lock utilise le store `in-memory` (`config/packages/lock.yaml`).
- **Couverture PCOV** : PCOV doit être activé sur le processus parent (`-d pcov.enabled=1 -d pcov.directory=/app/src`) et sur les workers enfants (`--passthru-php="'-d' 'pcov.enabled=1' '-d' 'pcov.directory=/app/src'"`). ParaTest fusionne les résultats des workers en un seul JUnit XML, un seul Clover XML, un seul site HTML et une seule couverture XML (`--coverage-xml`) dans `build/qa/infection-coverage/`, que Infection réutilise. La couverture est identique à l'exécution mono-processus (4 211 instructions couvertes sur 4 453, soit 94,57 % des lignes).
- **Synchronisation des versions** : ParaTest s'appuie sur des classes `@internal` de PHPUnit. Mettez à jour `phpunit/*` et `brianium/paratest` dans la même Pull Request. Le groupe Dependabot `phpunit-paratest` de `.github/dependabot.yaml` regroupe ces paquets.

Mesures avant et après (PHP 8.5.14, PHPUnit 13.5.5, ParaTest 7.31.0, PCOV 1.0.12, 4 processus, 549 tests et 5 251 assertions, poste de développement local) :

| Commande | Avant (PHPUnit) | Après (ParaTest) | Gain |
| --- | --- | --- | --- |
| `castor test -- --no-progress --colors=never` (durée murale) | 9,81 s | 5,55 s (clonage des bases et warmup inclus) | -43 % |
| `castor test` (moteur de tests seul) | 9,00 s | 3,25 s à 3,70 s | -59 % à -64 % |
| `castor qa:fast --no-fix --compact` (durée murale) | 25,11 s | 11,98 s | -52 % |
| `castor qa:fast --no-fix --compact` (étape tests) | 9,5 s | 3,6 s | -62 % |
| `castor qa` (étape `PHPUnit & Coverage`, PCOV) | 21,11 s (PHPUnit interne 14,94 s) | 9,35 s (ParaTest interne 6,17 s) | -56 % |

Le gain en CI GitHub Actions est à relever lors de l'exécution du workflow sur la Pull Request.

## Couverture PCOV, Xdebug et exécution en CI

- **Extension PCOV dormante en développement** : l'extension `pcov` est installée uniquement dans l'étape `frankenphp_dev` de `Dockerfile`. Dans `frankenphp/conf.d/20-app.dev.ini`, `pcov.enabled = 0` et `pcov.directory = /app/src` laissent PCOV inactif par défaut. Les commandes qui mesurent la couverture l'activent à la demande avec `php -d pcov.enabled=1 -d pcov.directory=/app/src`.
- **Désactivation de Xdebug dans les tâches QA et Pact** : toutes les tâches Castor de QA (`qa:changed`, `qa:fast`, `qa`, `test`, `phpstan`, `cs`, `cs-fix`, `arkitect`, `lint`, `infection`) et de contrats Pact (`pact:consumer`, `pact:provider`, y compris `php -S`) positionnent `XDEBUG_MODE=off` afin d'éviter la surcharge de Xdebug. Xdebug reste disponible hors tâches QA pour le débogage interactif.
- **Surcharge CI (`compose.ci.yaml`) et QA statique parallèle** : le job `tests` de `.github/workflows/ci.yaml` empile `compose.ci.yaml` au-dessus de `compose.yaml` et `compose.override.yaml` (via `COMPOSE_FILE`). Cette surcharge désactive Xdebug (`XDEBUG_MODE: "off"`), la surveillance de fichiers du worker (`FRANKENPHP_WORKER_CONFIG: ""`) et l'option `--watch` de FrankenPHP, place le volume PostgreSQL `database_data` en `tmpfs` (512 Mo), et monte les répertoires de cache persistés par `actions/cache@v4` pour Composer (`/tmp/composer-cache`), PHPStan (`/app/var/cache/phpstan`) et PHP-CS-Fixer (`/app/var/cache/php-cs-fixer`). Après un `cache:warmup`, `scripts/qa-static-ci.sh` exécute les vérifications statiques et `scripts/qa-lint.sh` en parallèle dans le conteneur `php` (voir [docs/architecture.md](../architecture.md)). En CI également, ParaTest produit la couverture XML PCOV dans `build/qa/infection-coverage/`, puis Infection la réutilise avec `--coverage=build/qa/infection-coverage` et `--skip-initial-tests`.

## URLs disponibles

Une fois la stack de développement démarrée (`castor start` ou `docker compose up --wait`), ouvrez :

- `/qa` : tableau de bord HTML affichant la dernière exécution, les indicateurs (vérifications réussies, durée, couverture de lignes, MSI Infection), les sorties de commandes dépliables et un sélecteur des 5 dernières exécutions.
- `/qa.json` : représentation JSON de la dernière exécution et de l'historique sur 5 exécutions (`?run=<id>` retourne une exécution précise).
- `/qa/coverage/` : rapport HTML de couverture de code PHPUnit.
- `/qa/infection` : rapport HTML de tests de mutation Infection.
- `/qa/docs/` : portail HTML de documentation généré par MkDocs Material (`build/docs/`).

## Artefacts stockés et historique

Chaque exécution écrit les fichiers suivants dans `build/qa/` :

- `build/qa/report.json` : résumé de la dernière exécution et sorties des outils.
- `build/qa/summary.json` : version allégée de `build/qa/report.json` sans les sorties brutes des outils (`output`), destinée à une lecture rapide.
- `build/qa/history.json` : historique glissant des 5 exécutions les plus récentes.
- `build/qa/junit.xml`, `build/qa/pact-consumer-junit.xml`, `build/qa/pact-provider-junit.xml` et `build/qa/clover.xml` : métriques PHPUnit, Pact et couverture exploitables par machine.
- `build/qa/coverage/` : site HTML de couverture PHPUnit.
- `build/qa/infection-coverage/` : couverture XML (`coverage-xml/`) et rapport JUnit (`junit.xml`) générés par ParaTest avec PCOV et réutilisés par Infection (`--coverage=build/qa/infection-coverage`).
- `build/qa/infection.html` et `build/qa/infection-summary.json` : rapports Infection configurés dans `infection.json5`.
