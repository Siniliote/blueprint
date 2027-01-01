# Exécuter plusieurs worktrees Git

Vous pouvez exécuter plusieurs copies de ce projet en parallèle grâce aux worktrees Git, par exemple pour affecter des agents de développement IA distincts à des tâches indépendantes.

Chaque worktree dispose de son propre nom de projet Docker Compose, de sa base PostgreSQL, de ses volumes Caddy et de ses ports hôtes. Tous les worktrees partagent l'image Docker `app-php-dev`, donc démarrer un nouveau worktree ne nécessite pas de reconstruire l'image.

## Démarrage rapide avec Castor

Créez un worktree pour une branche, générez sa configuration Docker isolée, démarrez les conteneurs et préparez la base de données de test :

```console
castor worktree:create feat/user-profile
```

La préparation de la base de test appelle `scripts/prepare-test-databases.sh` : le script crée et migre `app_test`, puis clone `app_test1..app_test<N>` (un clone par processus ParaTest) et préchauffe le cache `test`. Par défaut, `N` vaut `PARATEST_PROCESSES`, sinon `min(nproc, 4)`. Quatre clones vides occupent environ 120 Mo dans le `tmpfs` de 512 Mo (`app_test` et `app_test1..4` représentent 24 % du volume mesuré). Relancez le script avec `--processes=<N>` pour changer le nombre de clones, en tenant compte de ce plafond.

Par défaut, le worktree est créé dans le dossier non versionné `.worktrees/<branch>` à la racine du dépôt principal. Si `composer.lock` est identique à celui de l'arbre principal, `vendor/` est copié localement (`cp -a --reflink=auto`) afin d'éviter un `composer install` complet au démarrage du conteneur. Utilisez `--path` pour choisir un autre emplacement, `--base` pour partir d'une référence précise, `--no-copy-vendor` pour forcer une installation Composer fraîche, `--no-tmpfs-db` pour persister la base PostgreSQL sur disque plutôt qu'en RAM (`tmpfs`), ou `--no-start` pour créer le worktree sans démarrer les conteneurs.

Listez tous les worktrees avec leur nom de projet Compose, les URLs attribuées et l'état des conteneurs :

```console
castor worktree:list
```

Arrêtez les conteneurs, supprimez les volumes Docker et supprimez le worktree Git une fois la tâche terminée :

```console
castor worktree:remove feat/user-profile
```

## Utiliser des worktrees créés hors de Castor

Si vous créez un worktree avec `git worktree add` ou via un outil d'agent, Castor détecte automatiquement le worktree dès la première commande `castor` (`castor up`, `castor test`, `castor qa`, `castor sf`, etc.).

Lors de la première exécution dans un worktree, Castor crée deux fichiers ignorés par Git :

- `.env.worktree` : définit un `COMPOSE_PROJECT_NAME` unique, alloue des ports hôtes libres (`HTTP_PORT`, `HTTPS_PORT`, `HTTP3_PORT`) à partir de `8100`/`8543`, et configure `COMPOSE_FILE` pour inclure `compose.worktree.yaml`.
- `compose.worktree.yaml` : monte le répertoire `.git` partagé au même chemin absolu dans le conteneur `php` afin que les commandes `git` fonctionnent dans le conteneur, monte un volume externe partagé (`<repo>-composer-cache`) pour le cache Composer (`COMPOSER_CACHE_DIR`), et configure par défaut le volume PostgreSQL `database_data` en mémoire (`tmpfs`, limité à 512 Mo ; désactivable avec `--no-tmpfs-db`).

Si `.env.local` existe dans l'arbre de travail principal et pas dans le worktree, Castor le copie une fois lors de l'initialisation.

Pour générer ou régénérer ces fichiers sans démarrer les conteneurs :

```console
castor worktree:init
castor worktree:init --force
```

## Exécuter Docker Compose directement

Castor injecte `.env.worktree` automatiquement. Pour exécuter `docker compose` directement dans un worktree sans Castor, passez les deux fichiers d'environnement :

```console
docker compose --env-file .env --env-file .env.worktree up --detach --wait
```

## Nettoyage

Supprimez toujours un worktree avec `castor worktree:remove <branch-or-path>` (ou exécutez `castor down --volumes` dans le worktree avant `git worktree remove`) afin que ses volumes PostgreSQL et Caddy ne restent pas sur le disque.
