# ADR-0004 : Gestion explicite des erreurs (Result / Railway Oriented Programming) et Value Objects validés

**Statut** : Accepté<br>
**Date** : 2026-12-23<br>
**Stack cible** : PHP 8.5, PHPStan niveau `max` (`strict-rules`, `dead-code-detector`), PHPArkitect<br>
**Couches impactées** : `Shared/Utility`, `Shared/Domain`, `Shared/Infrastructure`, `*/Domain`, `*/Application`<br>
**ADR liés** :

- [ADR-0001 : Gestion des erreurs API avec RFC 9457 (Problem Details)](0001-api-error-handling-rfc-9457.md)
- [ADR-0002 : Types Doctrine DBAL 4 autoconfigurés pour les Value Objects et UUID](0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0003 : Séparation des responsabilités Lecture/Écriture (CQRS) et Événements de Domaine](0003-cqrs-and-domain-events-architecture.md)

---

## 1. Contexte et problème

Dans un Domaine riche (DDD), la création de Value Objects (`Email`, `UserId`, etc.) et l'exécution de règles métier échouent régulièrement sur des entrées utilisateur invalides.

1. **Les exceptions PHP sont invisibles dans les signatures** : contrairement aux types de retour, rien n'impose à l'appelant de gérer une exception de validation potentielle, et l'usage d'exceptions comme contrôle de flux standard masque les cas d'échec attendus.
2. **Deux natures d'erreurs doivent rester distinctes** :
   - **Échec métier attendu** (ex. adresse email invalide, plusieurs champs incorrects) : fait partie du contrat normal et doit apparaître explicitement dans le type de retour via `Result<TValue, TError>`.
   - **Erreur technique ou violation de contrat interne** (ex. perte de connexion base de données, donnée corrompue, bug de programmation) : relève d'une exception (`\RuntimeException`, `\LogicException`, `InvalidType`).
3. **Validation agrégée et typage statique strict** : la validation de plusieurs Value Objects doit pouvoir accumuler toutes les violations avant d'échouer (Notification Pattern), tout en restant entièrement vérifiée par PHPStan niveau `max` sans baseline.

---

## 2. Décision

Nous maintenons une implémentation interne sans dépendance externe dans `src/Shared/Utility/Result.php` (PHP pur, utilisable dans toutes les couches selon `phparkitect.php`), articulée autour de trois choix.

### 2.1. Type somme `Result<TValue, TError>`

`App\Shared\Utility\Result` est une classe `final readonly` générique covariante (`@template-covariant TValue`, `@template-covariant TError`) portant un indicateur explicite `private bool $isSuccess`. Elle accepte tout type en valeur (objets, scalaires, tableaux, `null`) et tout type en erreur (`\DomainException`, enums, objets métier).

| Catégorie | Méthodes | Rôle |
| --- | --- | --- |
| Construction | `Result::success($value)`, `Result::failure($error)` | Instancie un succès ou un échec sans constructeur public. |
| Inspection | `isSuccess()`, `isFailure()` | Teste l'état du résultat. |
| Extraction | `value()`, `error()`, `valueOr($default)`, `valueOrThrow(?callable $factory)` | Extrait la valeur ou l'erreur ; `value()` / `error()` lèvent `\LogicException` sur le mauvais état. |
| Composition (ROP) | `map($fn)`, `flatMap($fn)`, `mapError($fn)`, `recover($fn)`, `match($onSuccess, $onFailure)` | Chaîne les transformations sur les deux voies (succès / échec) avec pattern matching exhaustif. |
| Effets de bord | `tap($fn)`, `tapError($fn)` | Exécute un effet de bord (log, métrique) sans modifier le `Result`. |
| Agrégation | `Result::combine(array $results)` | Combine un tableau de `Result` et accumule toutes les erreurs (Notification Pattern). |

```mermaid
flowchart LR
    Input["Entrée brute\n(string / payload)"] --> Parse["Smart Constructor\nEmail::create($raw)"]

    Parse -->|"Valide"| S1["Success(Email)"]
    Parse -->|"Invalide"| F1["Failure(DomainException)"]

    S1 -->|"map(...) / flatMap(...)"| S2["Success(Valeur transformée)"]
    S1 -->|"règle refusée"| F2["Failure(Erreur métier)"]

    F1 -->|"court-circuit\n(map/flatMap ignorés)"| F2
    F2 -->|"mapError(...) / recover(...)"| F3["Résultat final"]

    S2 -->|"match / valueOrThrow"| Out["Exécution / Réponse"]
    F3 -->|"match / valueOrThrow"| Out
```

Exemple d'agrégation d'erreurs avec `Result::combine()` et `ValidationException::fromErrors()` (converti en HTTP `422` par `DomainExceptionResolver`, voir [ADR-0001](0001-api-error-handling-rfc-9457.md)) :

```php
$combined = Result::combine([
    'email' => Email::create($command->email),
    'userId' => UserId::create($command->userId),
]);

$values = $combined->valueOrThrow(
    static fn (array $errors): ValidationException => ValidationException::fromErrors($errors),
);
```

### 2.2. Smart Constructors typés (`AbstractStringValueObject`)

`App\Shared\Domain\ValueObject\AbstractStringValueObject` (implémentant `\Stringable`) applique le principe *Parse, don't validate* avec un constructeur `final protected function __construct(string $value)` :

- `create(string $value): Result<static, \DomainException>` : normalise via `normalize()` puis valide via `assertValid(string $normalized, string $raw)` et retourne un `Result`.
- `fromString(string $value): static` : raccourci appelant `create($value)->valueOrThrow()` lorsque l'appelant souhaite propager directement l'exception.
- `fromPersistence(string $value): static` : réhydrate une valeur issue du stockage de confiance sans relancer la validation métier (utilisé par `AbstractValueObjectStringType`, voir [ADR-0002](0002-doctrine-custom-types-for-value-objects-and-uuids.md)).
- `normalize(string $value): string` : centralise la normalisation (`trim()` par défaut, surchargeable par chaque Value Object).

### 2.3. Frontière entre `Result` et exceptions

| Situation | Mécanisme retenu | Exemple |
| --- | --- | --- |
| Validation d'entrée utilisateur / création de Value Object | `Result<VO, \DomainException>` | `Email::create($input)` |
| Validation simultanée de plusieurs champs | `Result::combine([...])` puis `ValidationException::fromErrors()` | Handler de commande ou fabrique d'agrégat |
| Règle métier bloquante sur un état inexistant ou en conflit | Exception Domaine dédiée | `UserNotFoundException`, `UserEmailAlreadyExistsException` |
| Corruption de donnée ou contrat technique violé | Exception technique / `\LogicException` | `InvalidType`, `Result::failure(...)->value()` |

---

## 3. Conséquences

### Positives

- Les échecs attendus apparaissent dans les signatures de retour et sont vérifiés par PHPStan niveau `max`.
- Un Value Object invalide ne peut pas être instancié via son constructeur public.
- `Result::combine()` permet de remonter toutes les erreurs de validation en une seule réponse HTTP `422`.
- Zéro dépendance tierce dans `Shared/Utility` et `Shared/Domain`.

### Négatives / Coûts

- Légère verbosité supplémentaire par rapport à un `throw` direct lorsque l'appelant manipule explicitement le `Result`.

### Risques et mitigations

- **Appel aveugle à `->value()` sans vérification préalable** : provoque une `\LogicException` (HTTP `500` sur l'API). Mitigation : privilégier `match()`, `valueOr()` ou `valueOrThrow()` aux frontières applicatives.
- **Usage excessif de `Result` pour des pannes techniques** : limiter `Result` aux échecs attendus et recouvrables ; conserver les exceptions pour les erreurs d'infrastructure (SQL, réseau, sérialisation).
- **Fiabilité du noyau fonctionnel** : `Result` et `AbstractStringValueObject` sont couverts par des tests unitaires exhaustifs et soumis au mutation testing Infection (`castor qa`).

---

## 4. Alternatives envisagées

- **Bibliothèque tierce de programmation fonctionnelle (`azjezz/psl`, `munusphp/munus`)** : rejetée car elle introduit une dépendance externe dans la couche Domain/Utility alors qu'une classe `Result` interne couvre l'ensemble des besoins en ~330 lignes sans couplage.
- **Interface `Result` avec deux classes `Ok` et `Err`** : rejetée car PHP ne dispose pas d'interfaces scellées (`sealed interface`), ce qui autoriserait des implémentations externes arbitraires et alourdirait le typage générique avec PHPStan.
- **Exceptions uniquement pour toute validation** : rejetée car elle masque les erreurs attendues dans les signatures et rend l'accumulation d'erreurs multi-champs moins directe.

---

## 5. Concepts de référence

- **Result / Either** (Rust, Haskell, Scala) : type somme représentant explicitement succès ou échec.
- **Railway Oriented Programming** (Scott Wlaschin) : chaînage linéaire sur deux voies via `map()` et `flatMap()`.
- **Parse, don't validate** (Alexis King) : construction d'objets typés garantissant leurs invariants dès l'instanciation.
- **Notification Pattern** (Martin Fowler) : agrégation de toutes les erreurs de validation avant de retourner au client.

---

## Références dans le dépôt

- `src/Shared/Utility/Result.php`
- `src/Shared/Domain/ValueObject/AbstractStringValueObject.php`
- `src/Shared/Domain/ValueObject/AbstractUid.php`
- `src/Shared/Domain/Exception/ValidationException.php`
- `src/User/Domain/ValueObject/Email.php`
- `src/Shared/Infrastructure/Resolver/DomainExceptionResolver.php`
