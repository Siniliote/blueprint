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

### Boucle rapide : `castor qa:fast`

`castor qa:fast` (alias `castor qa-fast`) enchaîne PHP-CS-Fixer (`fix` par défaut), PHPStan (`--no-progress`), PHPArkitect, les 4 linters Symfony et Doctrine (`lint:container`, `lint:yaml config/`, `lint:twig templates/`, `doctrine:schema:validate --skip-sync`), les vérifications documentaires (`markdownlint-cli2` et `lychee --offline`, sans build MkDocs) et PHPUnit sans couverture PCOV, Pact ni Infection. Toutes les étapes s'exécutent avec `XDEBUG_MODE=off`.

Options disponibles :

- `--no-fix` : vérifie PHP-CS-Fixer en lecture seule (`check --diff`).
- `--no-test` : ignore l'exécution de PHPUnit.
- `--no-docs` : ignore `markdownlint-cli2` et `lychee`.
- `--compact` : active le mode silencieux sur succès (`quiet-on-pass`) et l'arrêt immédiat au premier échec (`fail-fast`).

```console
castor qa:fast
castor qa:fast --no-fix --compact
castor qa:fast --compact --no-docs --no-test
```

En mode `--compact`, Castor supprime les bannières intermédiaires et nettoie les séquences ANSI (CSI et OSC) :

- PHP-CS-Fixer s'exécute avec `--show-progress=none --no-ansi`, PHPStan avec `--no-progress --error-format=raw --no-ansi`, PHPArkitect et les linters avec `--no-ansi`, et PHPUnit avec `--no-progress --colors=never`.
- Sur succès, la sortie se résume à une seule ligne (1 ligne et 112 octets mesurés sans ANSI, contre 94 lignes et 2 567 octets hors mode `--compact`).
- Sur échec (`fail-fast`), l'exécution s'arrête dès le premier outil ou sous-contrôle en erreur, affiche `FAIL <outil> (<durée>s, exit <code>)` suivi de la sortie complète nettoyée sans ANSI de ce seul outil, et retourne son code de sortie non nul.

Exemples réels de sorties en mode `--compact` :

```text
PASS cs (0.7s) | phpstan (1.4s) | arkitect (0.7s) | lint 4/4 (1.8s) | docs 2/2 (2.9s) | phpunit 549/549 (10.5s)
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

Par défaut, `castor qa` exécute toutes les vérifications même si un outil échoue en cours de route, puis retourne un code de sortie non nul lorsqu'au moins un outil échoue :

1. PHP-CS-Fixer (`check --diff`)
2. PHPStan (`analyse`)
3. PHPArkitect (`check`)
4. Linters Symfony (`lint:container`, `lint:yaml`, `lint:twig`) et validation du schéma Doctrine
5. Documentation (`markdownlint-cli2`, `lychee --offline` et build strict MkDocs Material dans `build/docs/`)
6. PHPUnit avec couverture PCOV (JUnit XML, Clover XML, HTML et couverture XML partagée dans `build/qa/infection-coverage/` via `php -d pcov.enabled=1 -d pcov.directory=/app/src`)
7. Tests de contrat Pact (`contract-consumer` et `contract-provider`) avec sorties JUnit XML (`XDEBUG_MODE=off`, y compris sur le serveur HTTP temporaire `php -S`)
8. Tests de mutation Infection avec sorties HTML et résumé JSON, réutilisant la couverture XML générée par PHPUnit (`--coverage=build/qa/infection-coverage`, avec `--skip-initial-tests` lorsque PHPUnit a réussi)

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

## Couverture PCOV, Xdebug et exécution en CI

- **Extension PCOV dormante en développement** : l'extension `pcov` est installée uniquement dans l'étape `frankenphp_dev` de `Dockerfile`. Dans `frankenphp/conf.d/20-app.dev.ini`, `pcov.enabled = 0` et `pcov.directory = /app/src` laissent PCOV inactif par défaut. Les commandes qui mesurent la couverture l'activent à la demande avec `php -d pcov.enabled=1 -d pcov.directory=/app/src`.
- **Désactivation de Xdebug dans les tâches QA et Pact** : toutes les tâches Castor de QA (`qa:changed`, `qa:fast`, `qa`, `test`, `phpstan`, `cs`, `cs-fix`, `arkitect`, `lint`, `infection`) et de contrats Pact (`pact:consumer`, `pact:provider`, y compris `php -S`) positionnent `XDEBUG_MODE=off` afin d'éviter la surcharge de Xdebug. Xdebug reste disponible hors tâches QA pour le débogage interactif.
- **Surcharge CI (`compose.ci.yaml`)** : le job `tests` de `.github/workflows/ci.yaml` empile `compose.ci.yaml` au-dessus de `compose.yaml` et `compose.override.yaml` (via `COMPOSE_FILE`). Cette surcharge désactive Xdebug (`XDEBUG_MODE: "off"`), la surveillance de fichiers du worker (`FRANKENPHP_WORKER_CONFIG: ""`) et l'option `--watch` de FrankenPHP, place le volume PostgreSQL `database_data` en `tmpfs` (512 Mo), et monte les répertoires de cache persistés par `actions/cache@v4` pour Composer (`/tmp/composer-cache`), PHPStan (`/app/var/cache/phpstan`) et PHP-CS-Fixer (`/app/var/cache/php-cs-fixer`). En CI également, PHPUnit produit la couverture XML PCOV dans `build/qa/infection-coverage/`, puis Infection la réutilise avec `--coverage=build/qa/infection-coverage` et `--skip-initial-tests`.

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
- `build/qa/infection-coverage/` : couverture XML (`coverage-xml/`) et rapport JUnit (`junit.xml`) générés par PHPUnit avec PCOV et réutilisés par Infection (`--coverage=build/qa/infection-coverage`).
- `build/qa/infection.html` et `build/qa/infection-summary.json` : rapports Infection configurés dans `infection.json5`.
