# Mocks isolés (WireMock) et Contract Testing (Pact)

Ce document explique comment exécuter ce Bounded Context (`User`) en isolation totale à l'aide de **WireMock**, comment exposer ses propres mocks aux autres dépôts, et comment sécuriser les contrats HTTP via **Pact** (côté Consumer et côté Provider).

---

## 1. Architecture Mock-Ready

Ce dépôt remplit deux rôles complémentaires dans l'architecture distribuée :

- **Provider (Producteur)** :
  - Expose ses stubs WireMock dans `mocks/provider/` (`mappings/` et `__files/`).
  - Empaquette ces stubs dans une image autonome via `mocks/Dockerfile` (basée sur `wiremock/wiremock:latest` avec `--global-response-templating`).
  - Vérifie son API réelle contre les contrats Pact des consommateurs grâce à la suite `contract-provider` et à l'endpoint de *Provider States* `POST /_pact/provider-states` (actif uniquement en `APP_ENV=test`).
- **Consumer (Consommateur)** :
  - Peut démarrer des conteneurs WireMock représentant les Bounded Contexts externes via `compose.mock.yaml` (profil Docker `mock`).
  - Pilote les URLs des services externes uniquement par variables d'environnement (voir `.env.example`), sans aucun couplage dans le code applicatif.
  - Définit et génère ses contrats consommateurs dans `tests/Contract/Consumer/` (fichiers JSON produits dans `build/pacts/`) et les publie vers un Pact Broker via `scripts/pact-publish.sh`.

---

## 2. Lancer le projet en mode isolé avec les mocks

### Variables d'environnement

Copiez les variables nécessaires depuis `.env.example` dans `.env.local` (non versionné) ou passez-les directement en ligne de commande / CI :

| Variable | Description | Valeur par défaut |
| --- | --- | --- |
| `PROVIDER_MOCK_PORT` | Port hôte du serveur WireMock de ce BC (`User`) | `8089` |
| `EXTERNAL_BC_MOCK_PORT` | Port hôte du serveur WireMock d'un BC externe | `8090` |
| `EXTERNAL_BC_MOCK_IMAGE` | Image Docker mock publiée par un BC externe | `wiremock/wiremock:latest` |
| `EXTERNAL_BC_API_URL` | URL de base injectée dans `php` pour appeler le BC externe | `http://external-bc-mock:8080` |
| `PACT_BROKER_BASE_URL` | URL du Pact Broker | (aucune) |
| `PACT_BROKER_TOKEN` | Jeton d'authentification Bearer du Pact Broker | (aucune) |
| `PACT_PROVIDER_BASE_URL` | URL HTTP locale de l'application en `APP_ENV=test` | `http://127.0.0.1:8081` |

### Démarrer la stack avec les mocks

Avec **Castor** :

```bash
castor mock:up --build
```

Ou directement avec **Docker Compose** :

```bash
docker compose \
  -f compose.yaml \
  -f compose.override.yaml \
  -f compose.mock.yaml \
  --profile mock \
  up --detach --wait --build
```

Les services exposés sont alors :
- Application Symfony : `https://localhost` (ou `http://localhost`)
- WireMock Provider (BC `User`) : `http://localhost:8089`
- WireMock BC externe : `http://localhost:8090`

Pour arrêter uniquement les conteneurs de mock :

```bash
castor mock:down
```

### Récupérer les mocks d'un Bounded Context distant

Deux stratégies sont disponibles pour consommer les mocks d'un autre dépôt :

1. **Par image Docker publiée (recommandé en CI et en local)** :
   Définissez `EXTERNAL_BC_MOCK_IMAGE=ghcr.io/acme/billing-bc-mock:latest` dans `.env.local` puis relancez `castor mock:up`.
2. **Par extraction locale dans `mocks/consumers/<bc>/`** via `scripts/fetch-external-mocks.sh` :

```bash
# Depuis une image Docker buildée avec mocks/Dockerfile
./scripts/fetch-external-mocks.sh external-bc --image ghcr.io/acme/billing-bc-mock:latest

# Ou depuis un dépôt Git distant contenant mocks/provider/
./scripts/fetch-external-mocks.sh external-bc --git git@github.com:acme/billing-bc.git --ref main
```

---

## 3. Ajouter ou mettre à jour un scénario WireMock

Tous les stubs exposés par ce Bounded Context se trouvent dans :

- `mocks/provider/mappings/` : définitions des requêtes/réponses WireMock.
- `mocks/provider/__files/` : payloads JSON volumineux référencés par `bodyFileName`.

### Conventions du dépôt

- **Templating Handlebars** : activé globalement via `--global-response-templating`. Utilisez :
  - `{{randomValue type='UUID'}}` pour les UUID dynamiques (`id`, `instance: urn:uuid:...`).
  - `{{now format="yyyy-MM-dd'T'HH:mm:ssXXX"}}` pour les horodatages ISO 8601 (`ATOM`).
  - `{{request.pathSegments.[2]}}` et `{{jsonPath request.body '$.email'}}` pour refléter les paramètres de la requête.
- **Erreurs RFC 9457** : toutes les réponses d'erreur doivent renvoyer `Content-Type: application/problem+json` avec les champs `type`, `title`, `status`, `code`, `detail` et `instance` (plus `errors[]` pour les `422`).
- **Priorités** : utilisez une priorité numérique plus basse (ex. `1` à `3`) pour les cas d'erreur ciblés ou les scénarios stateful, et `5` (ou `10` pour les fallbacks) pour les cas génériques.

### Scénarios fournis par défaut

| Scénario | Requête | Réponse attendue |
| --- | --- | --- |
| Liste des utilisateurs | `GET /api/users` | `200 OK` (`__files/users-list.json`) |
| Détail utilisateur | `GET /api/users/{uuid}` | `200 OK` (UUID et `updatedAt` dynamiques) |
| Création utilisateur | `POST /api/users` | `201 Created` + header `Location` |
| Mise à jour utilisateur | `PUT /api/users/{uuid}` | `200 OK` |
| Suppression utilisateur | `DELETE /api/users/{uuid}` | `204 No Content` |
| Cycle de vie stateful (`user-lifecycle`) | `GET` → `POST` (`lifecycle@example.com`) → `GET` → `DELETE` → `GET` sur `00000000-0000-7000-8000-000000000099` | `404` → `201` → `200` → `204` → `404` |
| UUID invalide (`400`) | `GET /api/users/not-a-uuid` | `400 Bad Request` (`invalid_user_id`) |
| Utilisateur introuvable (`404`) | `GET /api/users/00000000-0000-0000-0000-000000000000` | `404 Not Found` (`user_not_found`) |
| Email déjà utilisé (`409`) | `POST /api/users` avec `email: "existing@example.com"` | `409 Conflict` (`user_email_already_exists`) |
| Erreur de validation (`422`) | `POST /api/users` avec `email: "invalid-email"` | `422 Unprocessable Entity` (`validation_failed`) |
| Indisponibilité simulée (`503`) | Toute requête `/api/users*` avec header `X-Mock-Error: 503` | `503 Service Unavailable` + `Retry-After: 30` |

Pour réinitialiser les scénarios stateful en cours d'exécution :

```bash
curl -X POST http://localhost:8089/__admin/scenarios/reset
```

Pour reconstruire l'image Docker du mock après une modification :

```bash
castor mock:build
```

---

## 4. Exécuter les tests de contrat Pact

Les tests Pact reposent sur `pact-foundation/pact-php` (v10+, via FFI Rust `pact_ffi`, installé uniquement en `require-dev` et dans le stage `frankenphp_dev`).

### Tests Consumer (génération des fichiers `build/pacts/*.json`)

Les tests consommateurs résident dans `tests/Contract/Consumer/`. Ils démarrent un mock server Pact local en mémoire, exécutent le client HTTP contre ce serveur et écrivent le contrat dans `build/pacts/`.

```bash
castor pact:consumer
# ou :
docker compose exec -T php vendor/bin/phpunit --testsuite=contract-consumer
```

### Publication des Pacts vers un Pact Broker

```bash
PACT_BROKER_BASE_URL=https://pact-broker.example.com \
PACT_BROKER_TOKEN=your-secret-token \
castor pact:publish
```

Le script `scripts/pact-publish.sh` utilise l'image officielle `pactfoundation/pact-cli:latest` et déduit automatiquement la version (`git rev-parse --short HEAD`) et la branche Git courante si `PACT_CONSUMER_VERSION` et `PACT_CONSUMER_BRANCH` ne sont pas surchargés.

### Vérification Provider

La suite `tests/Contract/Provider/` vérifie l'API Symfony réelle (en `APP_ENV=test`) contre :
- les contrats du **Pact Broker** si `PACT_BROKER_BASE_URL` est défini ;
- les fichiers locaux dans `build/pacts/` sinon.

Avant chaque interaction, le vérificateur appelle `POST /_pact/provider-states` (`PactProviderStateController`, chargé uniquement en `env: 'test'`) pour réinitialiser la base de test et préparer les données attendues (`no users exist`, `a user exists`, `users exist`, `user email already exists`).

```bash
castor pact:provider
```

### Intégration dans le rapport QA (`/qa`)

Les suites **Pact Consumer** et **Pact Provider** sont exécutées automatiquement par `castor qa` et affichées dans le tableau de bord `/qa` (et `/qa.json`). Pour les ignorer lors d'une boucle rapide :

```bash
castor qa --no-pact
```

---

## 5. Intégration CI (snippet GitHub Actions)

Ajoutez les jobs suivants dans `.github/workflows/ci.yaml` (ou dans un workflow dédié `.github/workflows/contracts.yaml`) sans modifier les jobs existants :

```yaml
  build-mock-image:
    name: Build WireMock Provider Image
    runs-on: ubuntu-latest
    steps:
      - name: Checkout code
        uses: actions/checkout@v7
        with:
          persist-credentials: false
      - name: Lint mocks/Dockerfile (Hadolint)
        run: docker run --rm -i ghcr.io/hadolint/hadolint < mocks/Dockerfile
      - name: Build WireMock image
        run: docker build -f mocks/Dockerfile -t user-bc-mock:${{ github.sha }} .
      - name: Smoke test WireMock mappings
        run: |
          docker run -d --name provider-mock -p 8089:8080 user-bc-mock:${{ github.sha }}
          trap 'docker rm -f provider-mock || true' EXIT
          for _ in $(seq 1 20); do
            curl -fsS http://localhost:8089/__admin/health && break
            sleep 0.5
          done
          curl -fsS http://localhost:8089/api/users | grep -q "alice.martin@example.com"

  pact-consumer:
    name: Pact Consumer Tests & Publish
    runs-on: ubuntu-latest
    needs: tests
    steps:
      - name: Checkout code
        uses: actions/checkout@v7
        with:
          persist-credentials: false
      - name: Start dev stack
        run: docker compose up --detach --wait --build
      - name: Generate Consumer Pacts
        run: docker compose exec -T php vendor/bin/phpunit --testsuite=contract-consumer
      - name: Publish Pacts to Broker
        if: ${{ vars.PACT_BROKER_BASE_URL != '' }}
        env:
          PACT_BROKER_BASE_URL: ${{ vars.PACT_BROKER_BASE_URL }}
          PACT_BROKER_TOKEN: ${{ secrets.PACT_BROKER_TOKEN }}
          PACT_CONSUMER_VERSION: ${{ github.sha }}
          PACT_CONSUMER_BRANCH: ${{ github.ref_name }}
        run: ./scripts/pact-publish.sh

  pact-provider:
    name: Pact Provider Verification
    runs-on: ubuntu-latest
    needs: pact-consumer
    steps:
      - name: Checkout code
        uses: actions/checkout@v7
        with:
          persist-credentials: false
      - name: Start dev stack
        run: docker compose up --detach --wait --build
      - name: Prepare test database
        run: |
          docker compose exec -T php php bin/console -e test doctrine:database:create --if-not-exists
          docker compose exec -T php php bin/console -e test doctrine:migrations:migrate --no-interaction
      - name: Verify Provider against Pact contracts
        env:
          PACT_BROKER_BASE_URL: ${{ vars.PACT_BROKER_BASE_URL }}
          PACT_BROKER_TOKEN: ${{ secrets.PACT_BROKER_TOKEN }}
          PACT_PROVIDER_VERSION: ${{ github.sha }}
          PACT_PROVIDER_BRANCH: ${{ github.ref_name }}
          PACT_PUBLISH_VERIFICATION_RESULTS: ${{ vars.PACT_BROKER_BASE_URL != '' && 'true' || 'false' }}
        run: |
          docker compose exec -T \
            -e PACT_BROKER_BASE_URL \
            -e PACT_BROKER_TOKEN \
            -e PACT_PROVIDER_VERSION \
            -e PACT_PROVIDER_BRANCH \
            -e PACT_PUBLISH_VERIFICATION_RESULTS \
            php bash -c '
              set -euo pipefail
              APP_ENV=test php -d variables_order=EGPCS -S 127.0.0.1:8081 -t public >/tmp/pact-provider.log 2>&1 &
              SERVER_PID=$!
              trap "kill ${SERVER_PID} 2>/dev/null || true" EXIT
              for _ in $(seq 1 30); do
                curl -fsS http://127.0.0.1:8081/api/users >/dev/null 2>&1 && break
                sleep 0.2
              done
              PACT_PROVIDER_BASE_URL=http://127.0.0.1:8081 vendor/bin/phpunit --testsuite=contract-provider
            '
```
