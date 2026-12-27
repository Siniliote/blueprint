# ADR-0001 : Gestion des erreurs API avec RFC 9457 (Problem Details)

**Statut** : Accepté<br>
**Date** : 2026-12-22<br>
**Stack cible** : PHP 8.5, Symfony 8.2, NelmioApiDocBundle 5, PHPArkitect<br>
**Couches impactées** : `Shared/Problem`, `Shared/Infrastructure`, `Shared/UserInterface`, `*/Domain/Exception`, `*/Infrastructure/Problem`, `*/Infrastructure/Resolver`<br>
**ADR liés** :

- [ADR-0004 : Gestion explicite des erreurs (Result) et Value Objects validés](0004-functional-error-handling-result-and-validated-value-objects.md)
- [ADR-0005 : Documentation continue (Docs-as-Code)](0005-documentation-continue-docs-as-code.md)

---

## 1. Contexte et problème

L'API HTTP doit retourner un format d'erreur uniforme et exploitable par machine sur tous les endpoints `/api/*` :

- Les clients ont besoin d'identifiants d'erreur stables (`code`) pour traiter les cas connus sans analyser de texte libre.
- Les erreurs de validation ont besoin de pointeurs précis au niveau de chaque champ JSON.
- Les exceptions Domaine doivent rester exemptes de codes HTTP et de couplage au framework afin de respecter les règles DDD vérifiées par PHPArkitect.

---

## 2. Décision

### 2.1. Contrat d'erreur RFC 9457

Chaque erreur retournée sur `/api/*` utilise le type média `application/problem+json` et respecte la structure suivante :

| Champ | Requis | Type | Description |
| --- | --- | --- | --- |
| `type` | Oui | `string` (URI) | Identifie le type d'erreur (`/problems/{slug}` pour les erreurs cataloguées, `about:blank` pour les erreurs techniques génériques). |
| `title` | Oui | `string` | Résumé court et lisible du type d'erreur. |
| `status` | Oui | `int` | Code de statut HTTP. |
| `code` | Oui | `string` | Identifiant stable en `snake_case` exploitable par machine (ex. `validation_failed`, `user_not_found`). |
| `instance` | Oui | `string` | Identifiant unique `urn:uuid:<uuidv7>` généré par occurrence pour la corrélation avec les logs. |
| `detail` | Non | `string` | Explication lisible de l'occurrence. |
| `errors` | Non | `array` | Liste d'erreurs de validation par champ sur les réponses HTTP `422` (`pointer` RFC 6901, `detail`, `code` optionnel). |

!!! warning "Règle de divulgation d'information"
    Seules les exceptions Domaine et les exceptions Symfony Validator renseignent `detail`. Les exceptions HTTP techniques et les exceptions non gérées n'exposent aucun message interne : toute exception non gérée retombe sur `type: "about:blank"`, `status: 500` et `code: "internal_server_error"`.

### 2.2. Value Object immuable dédié

Nous utilisons un Value Object immuable `ProblemDetails` dans `src/Shared/Problem/ProblemDetails.php` plutôt qu'une dépendance tierce. Ce choix impose le champ obligatoire `code`, un typage strict `readonly` PHP 8.5 et des objets `ValidationError` typés sans dépendance externe.

### 2.3. Flux de résolution par couches

Les exceptions Domaine dans `src/*/Domain/Exception/` ne portent ni attribut HTTP ni code de statut. La conversion vers `ProblemDetails` s'effectue dans `Infrastructure` via une chaîne de resolvers priorisée :

```mermaid
flowchart LR
    Ex["Exception levée\n(Domain / Validator / DBAL / HTTP)"] --> Chain["ChainProblemResolver"]
    Chain --> R100["100 : ValidationFailedResolver"]
    Chain --> R85["85 : <Context>DomainExceptionResolver"]
    Chain --> R80["80 : DomainExceptionResolver"]
    Chain --> R60["60 : UniqueConstraintViolationResolver"]
    Chain --> R40["40 : HttpExceptionResolver"]
    Chain --> R0["Fallback : FallbackResolver (500)"]
    R100 & R85 & R80 & R60 & R40 & R0 --> PD["ProblemDetails\n(+ instance urn:uuid)"]
    PD --> Resp["application/problem+json"]
```

| Priorité | Resolver | Responsabilité |
| --- | --- | --- |
| `100` | `ValidationFailedResolver` | Convertit `ValidationFailedException` (directe ou via `#[MapRequestPayload]`) en HTTP `422` avec `errors` RFC 6901. |
| `85` | `<Context>DomainExceptionResolver` | Convertit les exceptions Domaine du Bounded Context (ex. `UserDomainExceptionResolver`) vers leur `ProblemTypeInterface` et conserve le message domaine dans `detail`. |
| `80` | `DomainExceptionResolver` | Convertit `ValidationException` partagée (issue de `Result::combine()`) en HTTP `422` avec `errors` RFC 6901. |
| `60` | `UniqueConstraintViolationResolver` | Convertit `UniqueConstraintViolationException` DBAL en HTTP `409 Conflict` sans exposer de détails SQL. |
| `40` | `HttpExceptionResolver` | Convertit `HttpExceptionInterface` Symfony vers son `ProblemType` sans exposer de messages techniques. |
| Fallback | `FallbackResolver` | Convertit tout autre `\Throwable` en `about:blank` (`500`, `internal_server_error`) sans `detail`. |

### 2.4. Exemples de payloads

<!-- markdownlint-disable MD046 -->
=== "Validation (422)"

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

=== "Erreur domaine (404)"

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

=== "Erreur technique (500)"

    ```json
    {
      "type": "about:blank",
      "title": "Internal Server Error",
      "status": 500,
      "code": "internal_server_error",
      "instance": "urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5c"
    }
    ```
<!-- markdownlint-enable MD046 -->

---

## 3. Conséquences

### Positives

- Les exceptions Domaine restent découplées de HTTP et de Symfony, et PHPArkitect vérifie cette frontière.
- `App\Shared` ne dépend d'aucun Bounded Context : chaque contexte enregistre ses propres types d'erreurs et resolvers via les tags d'autoconfiguration Symfony (`ProblemTypeProviderInterface`, `ProblemResolverInterface`).
- Toutes les erreurs API suivent un contrat unique, documenté en HTML (`/problems/{slug}`) et dans OpenAPI (`/api/doc.json`).
- Toute exception non enregistrée retombe sur HTTP `500` (`about:blank`) sans divulguer de détails internes.

### Négatives / Coûts

- Chaque nouveau Bounded Context exposant des erreurs métier doit déclarer un enum `ProblemTypeInterface`, un `ProblemTypeProviderInterface` et un `ProblemResolverInterface`.

### Risques et mitigations

- **Oubli de mapping d'une nouvelle exception Domaine** : toute exception non mappée retombe sur HTTP `500`. Les tests fonctionnels vérifient systématiquement le statut HTTP, `code`, `type` et l'en-tête `application/problem+json`.

---

## 4. Alternatives envisagées

- **Bibliothèque tierce `crell/api-problem`** : rejetée car elle ajoute une dépendance externe, n'impose pas le champ `code` et ne fournit pas de Value Objects `readonly` typés pour `errors`.
- **`ProblemNormalizer` natif de Symfony seul** : rejeté car il ne gère pas de catalogue d'erreurs métier par Bounded Context ni de génération automatique de la documentation `/problems/{slug}`.
- **Attributs `#[WithHttpStatus]` directement sur les exceptions Domaine** : rejetés car ils introduisent une dépendance à Symfony HttpKernel dans la couche Domain, ce qui contrevient aux règles d'isolation vérifiées par PHPArkitect.

---

## 5. Ajouter une nouvelle erreur domaine

1. Créer la classe d'exception pure dans `src/<Context>/Domain/Exception/`.
2. Ajouter un cas `snake_case` dans l'enum `ProblemTypeInterface` du contexte dans `src/<Context>/Infrastructure/Problem/` (ex. `UserProblemType`) et l'exposer via son `ProblemTypeProviderInterface`.
3. Mapper l'exception vers ce type dans le `ProblemResolverInterface` du contexte (`src/<Context>/Infrastructure/Resolver/`, `#[AsTaggedItem(priority: 85)]`).
4. Ajouter des tests unitaires ou fonctionnels vérifiant le statut HTTP, `code`, `type` et l'en-tête `application/problem+json`.

---

## Références dans le dépôt

| Emplacement | Contenu |
| --- | --- |
| `src/Shared/Problem/` | `ProblemDetails`, `ProblemTypeInterface`, `ProblemType`, `ProblemTypeProviderInterface`, `SharedProblemTypeProvider`, `ProblemTypeCatalog`, `ProblemInstanceIdGenerator`, `ValidationError` |
| `src/Shared/Infrastructure/Validation/` | `PropertyPathToJsonPointer`, `ViolationsToErrorsMapper` |
| `src/Shared/Infrastructure/Resolver/` | `ProblemResolverInterface`, `ChainProblemResolver` et resolvers partagés |
| `src/<Context>/Infrastructure/Problem/` | Enum `ProblemTypeInterface` et provider du contexte (ex. `UserProblemType`, `UserProblemTypeProvider`) |
| `src/<Context>/Infrastructure/Resolver/` | Resolver du contexte (ex. `UserDomainExceptionResolver`) |
| `src/Shared/Infrastructure/Http/` | `ProblemDetailsNormalizer`, `ProblemInstanceListener` (`kernel.exception`), `ProblemContentTypeListener` (`kernel.response`) |
| `src/Shared/UserInterface/Http/Controller/` | `ProblemTypeDocumentationController` (`GET /problems` et `GET /problems/{slug}`) |
| `src/Shared/UserInterface/OpenApi/` | `ProblemDetailsSchema` réutilisé dans les annotations OpenAPI |
