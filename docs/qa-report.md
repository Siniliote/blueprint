# Outil de rapport QA

Le visualiseur de rapport QA est un outil de développement qui agrège les résultats de la suite qualité du projet et les expose via HTTP, aux côtés du schéma OpenAPI (`/api/doc.json`) et du catalogue des types d'erreurs (`/problems`).

Cet outil est enregistré uniquement dans les environnements `dev` et `test` via `#[When(env: 'dev')]` et `#[When(env: 'test')]` sur `QaReportController`. Il n'est ni chargé ni exposé en production. Tous les artefacts générés se trouvent dans `build/qa/`, ignoré par Git et exclu de l'image de production.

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
6. PHPUnit avec couverture JUnit XML, Clover XML et HTML (`XDEBUG_MODE=coverage`)
7. Tests de contrat Pact (`contract-consumer` et `contract-provider`) avec sorties JUnit XML
8. Tests de mutation Infection avec sorties HTML et résumé JSON

Vous pouvez ignorer la couverture, Pact, Infection ou la documentation lorsque vous avez besoin d'une boucle de retour plus rapide. Les outils ignorés sont enregistrés dans le rapport avec le statut `skipped` afin de rester visibles dans le tableau de bord sans faire échouer la suite :

```console
castor qa --no-infection
castor qa --no-coverage --no-infection --no-pact --no-docs
```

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
- `build/qa/history.json` : historique glissant des 5 exécutions les plus récentes.
- `build/qa/junit.xml`, `build/qa/pact-consumer-junit.xml`, `build/qa/pact-provider-junit.xml` et `build/qa/clover.xml` : métriques PHPUnit, Pact et couverture exploitables par machine.
- `build/qa/coverage/` : site HTML de couverture PHPUnit.
- `build/qa/infection.html` et `build/qa/infection-summary.json` : rapports Infection configurés dans `infection.json5`.
