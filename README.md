# Blueprint

Base d'API Symfony 8.2 exécutée sur PHP 8.5, FrankenPHP (mode worker) et PostgreSQL 16.

Le projet fournit une structure de référence DDD et CQRS avec un Bounded Context exemple `User`, la gestion des erreurs RFC 9457, une chaîne QA complète, des mocks WireMock isolés, des tests de contrat Pact et la gestion de worktrees Git en parallèle.

## Stack

- **Structure du dépôt** : l'application Symfony, ses configurations QA et son `Dockerfile` résident dans `api/` (monté sur `/app` dans le conteneur `php`) ; la racine regroupe Docker Compose, Castor (`.castor/`), la documentation (`docs/`), les mocks (`mocks/`) et la CI (`.github/`).
- **Runtime** : PHP 8.5, Symfony 8.2, FrankenPHP (Caddy + mode worker), PostgreSQL 16
- **Persistance** : Doctrine ORM 3, types personnalisés Doctrine DBAL 4, Doctrine Migrations 4
- **Messagerie** : Symfony Messenger (bus de commandes, requêtes et événements)
- **Exécuteur de tâches** : [Castor](https://castor.jolicode.com/) (`.castor/`)
- **Qualité** : PHPUnit 13, PHPStan, PHP-CS-Fixer, PHPArkitect, ParaTest, Infection, linters Symfony
- **Mocks et contrats** : WireMock (`compose.mock.yaml`, `mocks/Dockerfile`) et Pact PHP (`pact-foundation/pact-php`)
- **Image de production** : image multi-stage rootless `debian:13-slim` (`USER 33`, cible `frankenphp_prod`)

## Prérequis

- [Docker Engine](https://docs.docker.com/engine/) et Docker Compose v2.10+
- [Castor](https://castor.jolicode.com/getting-started/installation/) (optionnel, recommandé pour les tâches locales)

## Démarrage rapide

Avec Castor :

```console
castor start
```

Ou directement avec Docker Compose :

```console
docker compose build --pull
docker compose up --detach --wait
```

Une fois la stack démarrée :

1. Ouvrez `https://localhost/api/users`.
2. Chargez des fixtures d'exemple si nécessaire avec `castor fixtures`.
3. Arrêtez les conteneurs avec `castor down` (ou `docker compose down --remove-orphans`).

## Endpoints HTTP

| Chemin | Environnements | Description |
| --- | --- | --- |
| `GET /api/users` | tous | Lister les utilisateurs |
| `POST /api/users/search` | tous | Rechercher et paginer les utilisateurs |
| `POST /api/users` | tous | Créer un utilisateur |
| `GET /api/users/{id}` | tous | Récupérer un utilisateur par UUID |
| `PUT /api/users/{id}` | tous | Mettre à jour un utilisateur |
| `DELETE /api/users/{id}` | tous | Supprimer un utilisateur |
| `GET /api/doc.json` | `dev`, `test` | Spécification OpenAPI JSON (NelmioApiDocBundle) |
| `GET /problems` | `dev`, `test` | Catalogue HTML des types d'erreurs RFC 9457 |
| `GET /problems/{slug}` | `dev`, `test` | Documentation HTML d'un type d'erreur spécifique |
| `GET /qa` | `dev`, `test` | Tableau de bord HTML du rapport QA (5 dernières exécutions) |
| `GET /qa.json` | `dev`, `test` | Rapport QA JSON et historique |
| `GET /qa/coverage/` | `dev`, `test` | Rapport HTML de couverture PHPUnit |
| `GET /qa/infection` | `dev`, `test` | Rapport HTML de tests de mutation Infection |
| `GET /qa/docs/` | `dev`, `test` | Portail HTML de documentation (MkDocs Material) |
| `POST /_pact/provider-states` | `test` | Endpoint d'initialisation des états provider Pact |

## Commandes courantes (Castor)

Exécutez `castor list` pour voir toutes les tâches disponibles.

| Commande | Description |
| --- | --- |
| `castor start` | Construire et démarrer la stack Docker de développement |
| `castor up` / `castor down` | Démarrer ou arrêter et supprimer les conteneurs |
| `castor bash` | Ouvrir un shell interactif dans le conteneur `php` |
| `castor sf <args>` | Exécuter une commande console Symfony (`bin/console`) |
| `castor composer <args>` | Exécuter une commande Composer dans le conteneur `php` |
| `castor migrate` | Exécuter les migrations Doctrine |
| `castor fixtures` | Charger les fixtures Doctrine |
| `castor db-reset` | Supprimer, recréer, migrer la base et charger les fixtures |
| `castor qa:fast` | Exécuter la boucle QA rapide (formatage, `cache:warmup`, vérifications statiques, 5 linters et documentation en parallèle, puis ParaTest sans couverture) |
| `castor docs:check` | Vérifier en parallèle la syntaxe Markdown et les liens internes de la documentation |
| `castor docs:build` / `castor docs:serve` | Générer (`build/docs/`) ou prévisualiser en local le site statique MkDocs Material |
| `castor qa` | Exécuter la suite QA complète (vérifications statiques, 5 linters et documentation en parallèle, puis couverture PCOV, Pact et Infection) et générer le rapport `/qa` |
| `castor test` | Exécuter la `Project Test Suite` en parallèle avec ParaTest (ou un fichier unique avec PHPUnit) |
| `castor phpstan` | Exécuter l'analyse statique PHPStan |
| `castor cs` / `castor cs-fix` | Vérifier ou corriger le style de code avec PHP-CS-Fixer |
| `castor arkitect` | Vérifier les frontières d'architecture avec PHPArkitect |
| `castor lint` | Exécuter les 5 contrôles de `api/scripts/qa-lint.sh` (conteneur, YAML, Twig, dump OpenAPI JSON et mapping Doctrine) |
| `castor infection` | Exécuter les tests de mutation Infection avec PCOV (`--diff` cible les lignes modifiées du diff Git) |
| `castor mock:up` / `castor mock:down` | Démarrer ou arrêter les services de mock isolés WireMock |
| `castor pact:consumer` / `castor pact:provider` | Exécuter les tests de contrat Pact consumer ou provider |
| `castor worktree:create <branch>` | Créer un worktree Git isolé avec sa propre stack Docker et ses ports |

## Build de production

La surcharge `compose.prod.yaml` cible l'étape `frankenphp_prod` dans `api/Dockerfile` (`debian:13-slim` rootless, dépendances `--no-dev`, `.env.local.php` compilé, classmap autoritaire).

La production nécessite des valeurs explicites pour `APP_SECRET` et `POSTGRES_PASSWORD` :

```console
APP_SECRET=<secret> POSTGRES_PASSWORD=<password> docker compose -f compose.yaml -f compose.prod.yaml up --build --detach --wait
```

## Documentation

### Contexte et gouvernance

- [Annuaire projet et outils externes](docs/PROJECT.md)
- [Contexte métier et produit](docs/CONTEXT.md)
- [Instructions pour les agents](AGENTS.md)

### Architecture et décisions de conception

- [Architecture et vue d'ensemble du projet](docs/architecture.md)
- [ADR-0001 : Gestion des erreurs API (RFC 9457)](docs/adr/0001-api-error-handling-rfc-9457.md)
- [ADR-0002 : Types personnalisés Doctrine DBAL 4 pour les Value Objects et UUID](docs/adr/0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0003 : Architecture CQRS et événements de domaine](docs/adr/0003-cqrs-and-domain-events-architecture.md)
- [ADR-0004 : Gestion fonctionnelle des erreurs (Result) et Value Objects validés](docs/adr/0004-functional-error-handling-result-and-validated-value-objects.md)
- [ADR-0005 : Construction d'une documentation complète et continue (Docs-as-Code)](docs/adr/0005-documentation-continue-docs-as-code.md)
- [ADR-0007 : Architecture d'autorisation hybride (RBAC et périmètre ReBAC)](docs/adr/0007-hybrid-authorization-rbac-rebac.md)

### Domaine

- [Domaine User](docs/domain/user.md)

### Outillage et exploitation

- [Outil de rapport QA](docs/guides/qa-report.md)
- [Mocks isolés (WireMock) et tests de contrat (Pact)](docs/guides/mock-and-contracts.md)
- [Exécuter plusieurs worktrees Git](docs/guides/worktrees.md)

## Licence

Ce projet est distribué sous licence [MIT](LICENSE).
