# ADR-0001 : Gestion des erreurs API avec RFC 9457 (Problem Details)

* **Statut** : Accepté
* **Date** : 2026-12-22

## Contexte

L'API HTTP nécessite un format d'erreur cohérent et exploitable par machine sur tous les endpoints `/api/*`.
Les clients ont besoin d'identifiants d'erreur stables pour gérer les échecs connus sans analyser de messages textuels.
Les erreurs de validation ont besoin de pointeurs au niveau champ correspondant directement aux payloads JSON des requêtes.
En parallèle, les exceptions Domaine doivent rester exemptes de codes HTTP et de couplage au framework afin de respecter les règles DDD vérifiées par PHPArkitect.

## Décision

### 1. Contrat d'erreur RFC 9457

Chaque erreur retournée sur `/api/*` utilise le type média `application/problem+json` et contient :

* `type` : URI identifiant le type d'erreur (`/problems/{slug}` pour les erreurs cataloguées, `about:blank` pour les erreurs techniques génériques).
* `title` : résumé court et lisible du type d'erreur.
* `status` : code de statut HTTP.
* `code` : identifiant obligatoire en `snake_case` exploitable par machine (par exemple `validation_failed`, `user_not_found`).
* `instance` : identifiant unique `urn:uuid:<uuidv7>` généré par occurrence pour la corrélation avec les logs et incidents.
* `detail` : explication lisible optionnelle de l'occurrence.
* `errors` : liste optionnelle d'erreurs de validation par champ sur les réponses HTTP `422`, chacune contenant :
  * `pointer` : JSON Pointer RFC 6901 (par exemple `/email`, `/lines/0/quantity`).
  * `detail` : message de validation lisible.
  * `code` : identifiant optionnel de règle en `snake_case` (par exemple `not_blank`, `invalid_email`).

### 2. Règle de divulgation d'information

Seules les exceptions Domaine et les exceptions Symfony Validator renseignent `detail`.
Les exceptions HTTP techniques et les exceptions non gérées n'exposent aucun message interne dans `detail`.
Les exceptions non gérées retombent sur `type: "about:blank"`, `status: 500` et `code: "internal_server_error"`.

### 3. Value Object immuable dédié plutôt que `crell/api-problem`

Nous avons implémenté un Value Object immuable `ProblemDetails` dans `src/Shared/Problem/ProblemDetails.php` au lieu d'ajouter `crell/api-problem` comme dépendance Composer.
Ce Value Object dédié impose le champ obligatoire `code`, un typage strict `readonly` PHP 8.5 et des éléments `ValidationError` typés sans aucune dépendance tierce.

### 4. Exceptions Domaine pures et résolution par couches

Les exceptions Domaine dans `src/*/Domain/Exception/` ne portent aucun attribut HTTP ni code de statut.
La conversion des exceptions en `ProblemDetails` s'effectue dans `src/Shared/Infrastructure/` via une chaîne de resolvers priorisée :

| Priorité | Resolver | Responsabilité |
| :--- | :--- | :--- |
| `100` | `ValidationFailedResolver` | Convertit `ValidationFailedException` (directe ou encapsulée par `#[MapRequestPayload]`) en HTTP `422` avec `errors` RFC 6901. |
| `85` | `<Context>DomainExceptionResolver` (ex. `UserDomainExceptionResolver`) | Convertit les exceptions Domaine du Bounded Context vers leur `ProblemTypeInterface` et conserve le message domaine dans `detail`. |
| `80` | `DomainExceptionResolver` | Convertit `ValidationException` partagée (issue de `Result::combine()`) en HTTP `422` avec `errors` RFC 6901. |
| `60` | `UniqueConstraintViolationResolver` | Convertit `UniqueConstraintViolationException` DBAL en HTTP `409 Conflict` sans exposer de détails SQL. |
| `40` | `HttpExceptionResolver` | Convertit les instances `HttpExceptionInterface` Symfony vers leur `ProblemType` sans exposer de messages techniques. |
| Fallback | `FallbackResolver` | Convertit tout autre `\Throwable` en `about:blank` (`500`, `internal_server_error`) sans `detail`. |

### 5. Organisation des modules

* `src/Shared/Problem/` : `ProblemDetails`, `ProblemTypeInterface`, `ProblemType`, `ProblemTypeProviderInterface`, `SharedProblemTypeProvider`, `ProblemTypeCatalog`, `ProblemInstanceIdGenerator`, `ValidationError`.
* `src/Shared/Infrastructure/Validation/` : `PropertyPathToJsonPointer`, `ViolationsToErrorsMapper`.
* `src/Shared/Infrastructure/Resolver/` : `ProblemResolverInterface`, `ChainProblemResolver` et les resolvers partagés.
* `src/<Context>/Infrastructure/Problem/` : enum `ProblemTypeInterface` spécifique au contexte et implémentation `ProblemTypeProviderInterface` (ex. `UserProblemType`, `UserProblemTypeProvider`).
* `src/<Context>/Infrastructure/Resolver/` : `ProblemResolverInterface` spécifique au contexte (ex. `UserDomainExceptionResolver`).
* `src/Shared/Infrastructure/Http/` : `ProblemDetailsNormalizer`, `ProblemInstanceListener` (`kernel.exception`), `ProblemContentTypeListener` (`kernel.response`).
* `src/Shared/UserInterface/Http/Controller/` : `ProblemTypeDocumentationController` servant la documentation HTML sur `GET /problems` et `GET /problems/{slug}`.
* `src/Shared/UserInterface/OpenApi/` : `ProblemDetailsSchema` réutilisé dans les réponses OpenAPI des contrôleurs.

## Exemples de payloads

### Erreur de validation (422)

```json
{
  "type": "https://localhost/problems/validation-failed",
  "title": "Validation Failed",
  "status": 422,
  "code": "validation_failed",
  "detail": "One or more fields failed validation.",
  "instance": "urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a",
  "errors": [
    {
      "pointer": "/email",
      "detail": "This value is not a valid email address.",
      "code": "invalid_email"
    }
  ]
}
```

### Erreur domaine (404)

```json
{
  "type": "https://localhost/problems/user-not-found",
  "title": "User Not Found",
  "status": 404,
  "code": "user_not_found",
  "detail": "User \"01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a\" not found.",
  "instance": "urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5b"
}
```

### Erreur technique par défaut (500)

```json
{
  "type": "about:blank",
  "title": "Internal Server Error",
  "status": 500,
  "code": "internal_server_error",
  "instance": "urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5c"
}
```

## Comment ajouter une nouvelle erreur domaine

1. Créer la classe d'exception pure dans `src/<Context>/Domain/Exception/`.
2. Ajouter un cas `snake_case` dans l'enum `ProblemTypeInterface` du contexte dans `src/<Context>/Infrastructure/Problem/` (ex. `UserProblemType`), et l'exposer via une implémentation de `ProblemTypeProviderInterface` (ex. `UserProblemTypeProvider`).
3. Mapper la classe d'exception vers ce type d'erreur dans le `ProblemResolverInterface` du contexte dans `src/<Context>/Infrastructure/Resolver/` (ex. `UserDomainExceptionResolver`, `#[AsTaggedItem(priority: 85)]`).
4. Ajouter des tests unitaires ou fonctionnels vérifiant le statut HTTP, `code`, `type` et l'en-tête `application/problem+json`.

## Conséquences

* Les exceptions Domaine restent découplées de HTTP et de Symfony, et PHPArkitect vérifie cette frontière.
* `App\Shared` ne dépend jamais d'aucun Bounded Context : chaque contexte contribue ses propres types d'erreurs et resolvers via les tags d'autoconfiguration Symfony (`ProblemTypeProviderInterface`, `ProblemResolverInterface`).
* Chaque erreur API suit un contrat unique et prévisible, documenté en HTML (`/problems/{slug}`) et en OpenAPI (`/api/doc.json`).
* Les exceptions non enregistrées retombent sur HTTP `500` (`about:blank`) au lieu de divulguer des détails internes.
