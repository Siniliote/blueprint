# ADR-0001: API Error Handling with RFC 9457 (Problem Details)

* **Status**: Accepted
* **Date**: 2026-12-22

## Context

The HTTP API needs a consistent, machine-readable error format across all `/api/*` endpoints.
Clients need stable error identifiers to handle known failures without parsing human-readable messages.
Validation failures need field-level pointers that map directly to JSON request payloads.
At the same time, Domain exceptions must remain free of HTTP status codes and framework coupling to respect the DDD rules enforced by PHPArkitect.

## Decision

### 1. RFC 9457 Error Contract

Every error returned on `/api/*` uses the `application/problem+json` media type and contains:

* `type`: URI identifying the error type (`/problems/{slug}` for cataloged errors, `about:blank` for generic technical errors).
* `title`: Short, human-readable summary of the problem type.
* `status`: HTTP status code.
* `code`: Required `snake_case` machine-readable identifier (for example `validation_failed`, `user_not_found`).
* `instance`: Unique `urn:uuid:<uuidv7>` identifier generated per occurrence for log and incident correlation.
* `detail`: Optional human-readable explanation of the occurrence.
* `errors`: Optional list of field validation errors on HTTP `422` responses, each with:
  * `pointer`: RFC 6901 JSON Pointer (for example `/email`, `/lines/0/quantity`).
  * `detail`: Human-readable validation message.
  * `code`: Optional `snake_case` rule identifier (for example `not_blank`, `invalid_email`).

### 2. Information Disclosure Rule

Only Domain exceptions and Symfony Validator exceptions populate `detail`.
Technical HTTP exceptions and unhandled exceptions do not expose internal messages in `detail`.
Unhandled exceptions fall back to `type: "about:blank"`, `status: 500`, and `code: "internal_server_error"`.

### 3. Custom Immutable Value Object Instead of `crell/api-problem`

We implemented an immutable `ProblemDetails` value object in `src/Shared/Problem/ProblemDetails.php` instead of adding `crell/api-problem` as a Composer dependency.
The custom value object enforces the project's required `code` field, strict PHP 8.5 readonly types, and typed `ValidationError` items with zero third-party dependency.

### 4. Pure Domain Exceptions and Layered Resolution

Domain exceptions in `src/*/Domain/Exception/` carry no HTTP attributes or status codes.
The mapping from exceptions to `ProblemDetails` happens in `src/Shared/Infrastructure/` through a prioritized resolver chain:

| Priority | Resolver | Responsibility |
| :--- | :--- | :--- |
| `100` | `ValidationFailedResolver` | Maps `ValidationFailedException` (direct or wrapped by `#[MapRequestPayload]`) to HTTP `422` with RFC 6901 `errors`. |
| `85` | `<Context>DomainExceptionResolver` (e.g. `UserDomainExceptionResolver`) | Maps Bounded Context Domain exceptions to their context `ProblemTypeInterface` and preserves the domain message in `detail`. |
| `80` | `DomainExceptionResolver` | Maps shared `ValidationException` (from `Result::combine()`) to HTTP `422` with RFC 6901 `errors`. |
| `60` | `UniqueConstraintViolationResolver` | Maps DBAL `UniqueConstraintViolationException` to HTTP `409 Conflict` without leaking SQL details. |
| `40` | `HttpExceptionResolver` | Maps Symfony `HttpExceptionInterface` instances to their `ProblemType` without exposing technical messages. |
| Fallback | `FallbackResolver` | Maps any remaining `\Throwable` to `about:blank` (`500`, `internal_server_error`) with no `detail`. |

### 5. Module Layout

* `src/Shared/Problem/`: `ProblemDetails`, `ProblemTypeInterface`, `ProblemType`, `ProblemTypeProviderInterface`, `SharedProblemTypeProvider`, `ProblemTypeCatalog`, `ProblemInstanceIdGenerator`, `ValidationError`.
* `src/Shared/Infrastructure/Validation/`: `PropertyPathToJsonPointer`, `ViolationsToErrorsMapper`.
* `src/Shared/Infrastructure/Resolver/`: `ProblemResolverInterface`, `ChainProblemResolver`, and shared resolvers.
* `src/<Context>/Infrastructure/Problem/`: context-specific `ProblemTypeInterface` enum and `ProblemTypeProviderInterface` implementation (e.g. `UserProblemType`, `UserProblemTypeProvider`).
* `src/<Context>/Infrastructure/Resolver/`: context-specific `ProblemResolverInterface` (e.g. `UserDomainExceptionResolver`).
* `src/Shared/Infrastructure/Http/`: `ProblemDetailsNormalizer`, `ProblemInstanceListener` (`kernel.exception`), `ProblemContentTypeListener` (`kernel.response`).
* `src/Shared/UserInterface/Http/Controller/`: `ProblemTypeDocumentationController` serving HTML documentation on `GET /problems` and `GET /problems/{slug}`.
* `src/Shared/UserInterface/OpenApi/`: `ProblemDetailsSchema` reused in OpenAPI responses on controllers.

## Example Payloads

### Validation Error (422)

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

### Domain Error (404)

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

### Technical Fallback Error (500)

```json
{
  "type": "about:blank",
  "title": "Internal Server Error",
  "status": 500,
  "code": "internal_server_error",
  "instance": "urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5c"
}
```

## How to Add a New Domain Error

1. Create the pure exception class in `src/<Context>/Domain/Exception/`.
2. Add a `snake_case` case to the context's `ProblemTypeInterface` enum in `src/<Context>/Infrastructure/Problem/` (e.g. `UserProblemType`), and expose it through a `ProblemTypeProviderInterface` implementation (e.g. `UserProblemTypeProvider`).
3. Map the exception class to that problem type in the context's `ProblemResolverInterface` in `src/<Context>/Infrastructure/Resolver/` (e.g. `UserDomainExceptionResolver`, `#[AsTaggedItem(priority: 85)]`).
4. Add unit or functional tests verifying the HTTP status, `code`, `type`, and `application/problem+json` header.

## Consequences

* Domain exceptions stay decoupled from HTTP and Symfony, and PHPArkitect enforces that boundary.
* `App\Shared` never depends on any Bounded Context: each context contributes its own problem types and resolvers via Symfony autoconfiguration tags (`ProblemTypeProviderInterface`, `ProblemResolverInterface`).
* Every API error follows a single predictable contract, documented both as HTML (`/problems/{slug}`) and in OpenAPI (`/api/doc.json`).
* Unregistered exceptions fall back to HTTP `500` (`about:blank`) rather than leaking internal details.
