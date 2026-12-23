# ADR-0004 : Gestion explicite des erreurs (Result / Railway Oriented Programming) et Value Objects validés

- **Statut** : Accepté
- **Date** : 2026-12-23
- **Stack cible** : PHP 8.5, PHPStan niveau 6+ (zéro baseline)
- **Couches impactées** : `Shared/Utility`, `Shared/Domain`, `Shared/Infrastructure`, `*/Domain`, `*/Application`
- **ADR liés** :
  - [ADR-0001 — Gestion des erreurs API (RFC 9457)](0001-api-error-handling-rfc-9457.md)
  - [ADR-0002 — Types Doctrine auto-configurés pour les Value Objects et Identifiants UUID](0002-doctrine-custom-types-for-value-objects-and-uuids.md)
  - [ADR-0003 — Séparation des responsabilités Lecture/Écriture (CQRS) et Événements de Domaine](0003-cqrs-and-domain-events-architecture.md)

---

## 1. Concepts de référence établis

Ce composant de `blueprint_old` (`Utility/Result.php` + `ValidatedValueObjectTrait` + `AbstractStringValueObject`) s'appuie directement sur plusieurs concepts classiques et documentés du génie logiciel et de la programmation fonctionnelle :

| Concept de référence | Origine / Écosystème | Rôle dans notre architecture |
|---|---|---|
| **Result Type / Monade `Either`** | Rust (`Result<T, E>`), Haskell / Scala / fp-ts (`Either<L, R>`), Kotlin / Swift / F# | Type somme représentant explicitement soit un succès (`TValue`), soit un échec (`TError`) dans la signature de retour. |
| **Railway Oriented Programming (ROP)** | **Scott Wlaschin** (*Domain Modeling Made Functional*) | Chaînage fluide d'opérations faillibles sur deux voies parallèles (*Success* / *Failure*) via `map()` et `flatMap()` (`bind`), sans pyramide de `if` ni `try/catch`. |
| **Errors as Values** | Go, Rust, programmation fonctionnelle | Sépare les **échecs métier attendus** (valeurs retournées) des **pannes techniques exceptionnelles** (exceptions). |
| **Smart Constructor** & **Parse, don't validate** | **Alexis King** / **Yaron Minsky** (*Make Illegal States Unrepresentable*) | Constructeur `protected`/`private` + factory `create()` retournant un `Result` : un Value Object invalide ne peut **jamais** exister en mémoire. |
| **Notification Pattern / Applicative Validation** | **Martin Fowler** / Haskell `Validation` | Extension v2 permettant de combiner plusieurs `Result` afin d'accumuler **toutes** les erreurs d'un formulaire ou payload au lieu de s'arrêter à la première. |

---

## 2. Contexte & Problème

Dans un Domaine riche (DDD), la création de Value Objects (`Email`, `PhoneNumber`, `Money`, `DateRange`) et l'exécution de règles métier échouent fréquemment sur des entrées utilisateur invalides.

1. **Les exceptions PHP sont invisibles dans les signatures** : contrairement aux types de retour, rien n'oblige un appelant à traiter une `ValidationException` potentielle, et l'utilisation d'exceptions comme contrôle de flux standard a un coût (capture de stack trace, flux non linéaire).
2. **Séparer deux natures d'erreurs** :
   - **Échec métier attendu** (ex. email mal formé, transition refusée, solde insuffisant) → fait partie du contrat normal, doit être **explicite** dans le type de retour via `Result<TValue, TError>`.
   - **Erreur technique / violation de contrat interne** (ex. perte de connexion BDD, donnée corrompue en base, bug de programmation) → relève d'une **exception** (`\RuntimeException`, `\LogicException`, `ValueNotConvertible`).
3. **Limites identifiées dans l'implémentation `blueprint_old`** :
   - `Result` contraignait artificiellement `$value` à `?object` et `$error` à `?\Throwable`, empêchant de transporter des scalaires (`string`, `int`, `array`) ou des erreurs métier légères (Enum / DTO), tout en générant **9 erreurs PHPStan** ignorées dans `phpstan-baseline.neon`.
   - `ValidatedValueObjectTrait::create(...$args)` utilisait un variadique non typé, détruisant l'autocomplétion IDE et la vérification statique des arguments.
   - Absence de `match()`, `mapError()`, `tap()`, `recover()` et d'un combinateur `Result::combine()` (Notification Pattern) pour valider plusieurs Value Objects ensemble.

---

## 3. Décision architecturale

Nous conservons une implémentation **interne et sans dépendance externe** dans `src/Business/Shared/Utility/` (couche `SharedUtility`, autorisée dans `SharedDomain` et `Domain` par Deptrac), modernisée autour de **quatre décisions** :

1. **`Result<TValue, TError>` généralisé et 100 % compatible PHPStan** :
   - Accepte **tout type** `TValue` (objets, scalaires, tableaux, `null`) et **tout type** `TError` (objets d'erreur métier / Enums / `\Throwable`).
   - État porté par un booléen explicite `private bool $isSuccess` (et non `null === $this->error`), en `final readonly class`, avec génériques covariants (`@template-covariant`).
   - Enrichi des opérateurs ROP complets : `map`, `flatMap`, `mapError`, `recover`, `tap`, `tapError`, `match`, `valueOr`, `valueOrThrow`, et combinateur applicatif `combine` / `all`.
2. **Hiérarchie d'erreurs métier explicite (sans surcharge `\Throwable` obligatoire)** :
   - Introduire un objet léger `ValidationError` / `ValidationErrorList` (Notification Pattern) ou un contrat `DomainError` utilisable comme `TError` — convertible en `ValidationException` aux frontières (`valueOrThrow()` ou `CommandHandler`).
3. **Smart Constructors fortement typés (fin du variadique `...$args`)** :
   - `AbstractStringValueObject` expose `create(string $value): Result` (signature typée !) + `fromString(string $value): static` (raccourci qui lève si invalide) + `reconstitute(string $value): static` (optionnel pour la couche persistance).
   - Normalisation centralisée dans une méthode `normalize(string $value): string` unique appelée avant validation et à la construction.
4. **Règle d'usage claire aux frontières** :
   - **Jamais** d'appel aveugle à `->value()` sans avoir vérifié `isSuccess()` / `match()` / `valueOrThrow()` (évite les `500 LogicException` sur mauvaise entrée utilisateur).

---

## 4. Architecture & Flux (Railway Oriented Programming)

```mermaid
flowchart LR
    Input["Entrée brute\n(string / payload)"] --> Parse["Smart Constructor\nEmail::create($raw)"]

    Parse -->|"Valide"| S1["Success(Email)"]
    Parse -->|"Invalide"| F1["Failure(ValidationError)"]

    S1 -->|"map(Author::create)"| S2["Success(Author)"]
    S2 -->|"flatMap(verifyDomainPolicy)"| S3["Success(Author)"]
    S2 -->|"règle refusée"| F2["Failure(PolicyError)"]

    F1 -->|"court-circuit\n(map/flatMap ignorés)"| F2
    F2 -->|"mapError(toHttpOrDomainError)"| F3["Failure(MappedError)"]

    S3 -->|"match(onSuccess, onFailure)"| Out["Réponse / Commande exécutée"]
    F3 -->|"match(onSuccess, onFailure)"| Out
```

### Positionnement dans les couches (`Deptrac`)

- `SharedUtility` (`src/Business/Shared/Utility/Result.php`) : **0 dépendance** (PHP pur). Utilisable par `SharedDomain`, `Domain`, `Application` et `Infrastructure`.
- `SharedDomain` (`ValueObject/`, `Exception/` ou `Error/`) : dépend uniquement de `SharedUtility` et des assertions (`webmozart/assert` ou validateurs purs).

---

## 5. Spécification détaillée des composants

### 5.1. Classe `Result<TValue, TError>` (`src/Business/Shared/Utility/Result.php`)

```php
<?php

declare(strict_types=1);

namespace App\Business\Shared\Utility;

/**
 * Type somme représentant le succès (TValue) ou l'échec (TError) d'une opération.
 *
 * @template-covariant TValue
 * @template-covariant TError
 */
final readonly class Result
{
    /**
     * @param TValue|null $value
     * @param TError|null $error
     */
    private function __construct(
        private bool $isSuccess,
        private mixed $value,
        private mixed $error,
    ) {
    }

    /**
     * @template TSuccess
     * @param TSuccess $value
     * @return self<TSuccess, never>
     */
    public static function success(mixed $value): self
    {
        return new self(true, $value, null);
    }

    /**
     * @template TFailure
     * @param TFailure $error
     * @return self<never, TFailure>
     */
    public static function failure(mixed $error): self
    {
        return new self(false, null, $error);
    }

    public function isSuccess(): bool
    {
        return $this->isSuccess;
    }

    public function isFailure(): bool
    {
        return !$this->isSuccess;
    }

    /**
     * @return TValue
     * @throws \LogicException
     */
    public function value(): mixed
    {
        if (!$this->isSuccess) {
            throw new \LogicException('Cannot get value from a failure Result.');
        }

        /** @var TValue */
        return $this->value;
    }

    /**
     * @return TError
     * @throws \LogicException
     */
    public function error(): mixed
    {
        if ($this->isSuccess) {
            throw new \LogicException('Cannot get error from a success Result.');
        }

        /** @var TError */
        return $this->error;
    }

    /**
     * Retourne la valeur ou lève l'erreur (si Throwable) ou une exception fournie.
     *
     * @param (callable(TError): \Throwable)|null $exceptionFactory
     * @return TValue
     */
    public function valueOrThrow(?callable $exceptionFactory = null): mixed
    {
        if ($this->isSuccess) {
            /** @var TValue */
            return $this->value;
        }

        if (null !== $exceptionFactory) {
            /** @var TError $error */
            $error = $this->error;
            throw $exceptionFactory($error);
        }

        if ($this->error instanceof \Throwable) {
            throw $this->error;
        }

        throw new \LogicException('Failure error is not Throwable; provide an $exceptionFactory.');
    }

    /**
     * @template TDefault
     * @param TDefault $default
     * @return TValue|TDefault
     */
    public function valueOr(mixed $default): mixed
    {
        return $this->isSuccess ? $this->value : $default;
    }

    /**
     * Transforme la valeur en cas de succès (Functor).
     *
     * @template TNewValue
     * @param callable(TValue): TNewValue $fn
     * @return self<TNewValue, TError>
     */
    public function map(callable $fn): self
    {
        if (!$this->isSuccess) {
            /** @var self<TNewValue, TError> */
            return $this;
        }

        /** @var TValue $value */
        $value = $this->value;

        return self::success($fn($value));
    }

    /**
     * Chaîne une opération qui retourne elle-même un Result (Monad / bind).
     *
     * @template TNewValue
     * @template TNewError
     * @param callable(TValue): self<TNewValue, TNewError> $fn
     * @return self<TNewValue, TError|TNewError>
     */
    public function flatMap(callable $fn): self
    {
        if (!$this->isSuccess) {
            /** @var self<TNewValue, TError|TNewError> */
            return $this;
        }

        /** @var TValue $value */
        $value = $this->value;

        return $fn($value);
    }

    /**
     * Transforme l'erreur en cas d'échec.
     *
     * @template TNewError
     * @param callable(TError): TNewError $fn
     * @return self<TValue, TNewError>
     */
    public function mapError(callable $fn): self
    {
        if ($this->isSuccess) {
            /** @var self<TValue, TNewError> */
            return $this;
        }

        /** @var TError $error */
        $error = $this->error;

        return self::failure($fn($error));
    }

    /**
     * Pattern matching exhaustif forçant le traitement des deux branches.
     *
     * @template TResult
     * @param callable(TValue): TResult $onSuccess
     * @param callable(TError): TResult $onFailure
     * @return TResult
     */
    public function match(callable $onSuccess, callable $onFailure): mixed
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;

            return $onSuccess($value);
        }

        /** @var TError $error */
        $error = $this->error;

        return $onFailure($error);
    }

    /**
     * Exécute un effet de bord (log, métrique) en cas de succès sans altérer le Result.
     *
     * @param callable(TValue): void $fn
     * @return self<TValue, TError>
     */
    public function tap(callable $fn): self
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;
            $fn($value);
        }

        return $this;
    }

    /**
     * Combine plusieurs Result en accumulant TOUTES les erreurs (Notification Pattern).
     *
     * @template K of array-key
     * @template V
     * @template E
     * @param array<K, self<V, E>> $results
     * @return self<array<K, V>, non-empty-array<K, E>>
     */
    public static function combine(array $results): self
    {
        $values = [];
        $errors = [];

        foreach ($results as $key => $result) {
            if ($result->isFailure()) {
                $errors[$key] = $result->error();
            } else {
                $values[$key] = $result->value();
            }
        }

        if ([] !== $errors) {
            return self::failure($errors);
        }

        return self::success($values);
    }
}
```

#### Exemple d'utilisation avec `Result::combine()` (Notification Pattern)

```php
$combined = Result::combine([
    'email' => Email::create($command->authorEmail),
    'phone' => PhoneNumber::create($command->phone),
]);

// Si email ET phone sont invalides, $combined->error() contient LES DEUX erreurs !
$values = $combined->valueOrThrow(
    static fn (array $errors): ValidationException => ValidationException::fromErrors($errors),
);
```

---

### 5.2. Value Objects validés sans variadique (`AbstractStringValueObject`)

En v2, on supprime `ValidatedValueObjectTrait::create(...$args)` (trop faiblement typé) au profit d'un **Smart Constructor typé** directement sur `AbstractStringValueObject` :

```php
abstract readonly class AbstractStringValueObject implements ValueObjectInterface, \Stringable
{
    final protected function __construct(public string $value)
    {
    }

    /**
     * @return Result<static, ValidationException>
     */
    final public static function create(string $value): Result
    {
        $normalized = static::normalize($value);

        try {
            static::validate($value, $normalized);

            return Result::success(new static($normalized));
        } catch (InvalidArgumentException $e) {
            return Result::failure(
                new ValidationException(
                    \sprintf('%s validation failed: %s', static::class, $e->getMessage()),
                    previous: $e,
                )
            );
        }
    }

    /**
     * Raccourci quand l'appelant veut propager directement l'exception (ex. CommandHandler, fixtures).
     *
     * @throws ValidationException
     */
    final public static function fromString(string $value): static
    {
        return static::create($value)->valueOrThrow();
    }

    /**
     * Normalisation par défaut (surchargeable dans Email, PhoneNumber...).
     */
    protected static function normalize(string $value): string
    {
        return $value;
    }

    /**
     * @throws InvalidArgumentException
     */
    abstract protected static function validate(string $rawValue, string $normalizedValue): void;
}
```

Bénéfices immédiats :
- `Email::create(123)` est **refusé à l'analyse statique PHPStan** et en runtime PHP (`TypeError`) au lieu d'exiger un `Assert::count` / `Assert::string` manuel.
- `final protected function __construct(public string $value)` rend `new static($normalized)` **100 % sûr pour PHPStan** (suppression de l'erreur `Unsafe usage of new static()`).
- `normalize()` garantit que `Email` applique exactement la même normalisation (`mb_strtolower(mb_trim($value))`) à la validation **et** au stockage !

---

### 5.3. Rationalisation des Exceptions de Validation

Dans `blueprint_old`, coexistaient **trois** types d'exceptions (`Webmozart\Assert\InvalidArgumentException`, `InvalidValueObjectDataException`, `ValidationException`) de façon incohérente (`Email` documentait `@throws InvalidValueObjectDataException` sans jamais la lever).

En v2, simplifier autour d'une convention unique :
- **`ValidationException`** (`extends \DomainException`) : erreur de validation métier standard (capable de porter soit un message unique, soit une map `array<string, string|ValidationException>` issue de `Result::combine()`).
- Supprimer `InvalidValueObjectDataException` (redondante avec `ValidationException`) ou la réserver exclusivement aux erreurs de structure de désérialisation (`fromArray()`).

---

## 6. Options considérées & Arbitrages

### 6.1. Implémentation maison vs Bibliothèque tierce (`azjezz/psl`, `munusphp/munus`)

| Option | Avantages | Inconvénients | Décision |
|---|---|---|---|
| Bibliothèque FP externe (`munus`, `azjezz/psl`) | Riche fonctionnellement | Ajoute une dépendance externe dans `SharedUtility`/`Domain`, API parfois lourde ou non idiomatique au projet | Rejetée |
| **Classe `Result` interne (~150 lignes) dans `SharedUtility`** | Zéro dépendance externe, 100 % alignée PHP 8.4 + PHPStan 2, parfaitement maîtrisée et extensible | Maintenance interne minime (classe purement mathématique et très stable) | **Retenue** |

### 6.2. Classe unique `Result` vs Hiérarchie scellée `Ok` / `Err`

| Option | Avantages | Inconvénients | Décision |
|---|---|---|---|
| Interface `Result` + `Ok` / `Err` (2 classes) | Plus proche des ADT Rust/Haskell ; `instanceof Ok` natif | PHP n'a pas de `sealed interface` : n'importe qui peut implémenter `Result` ; 3 fichiers ; typage `instanceof` plus verbeux avec les génériques PHPStan | Alternative viable |
| **`final readonly class Result` avec flag `bool $isSuccess` + `match()`** | Scellée nativement (`final` + constructeur privé), 1 seul fichier, combinateur `combine()` natif, ergonomie ROP très directe | Pas de narrowing `instanceof` (compensé par `match()` et `valueOrThrow()`) | **Retenue** |

### 6.3. Quand utiliser `Result` vs une Exception ?

| Situation | Mécanisme recommandé | Exemple |
|---|---|---|
| Validation d'entrée utilisateur / création de VO | **`Result<VO, ValidationException>`** | `Email::create($input)`, `PhoneNumber::create($input)` |
| Validation multiple (formulaire, DTO, commande) | **`Result::combine([...])`** (Notification Pattern) | Valider `Email` + `PhoneNumber` + `Address` ensemble |
| Violation d'invariant interne ou corruption BDD | **Exception** | `ValueNotConvertible` en lecture Doctrine, `GreetingNotFoundException` |
| Bug de programmation / contrat violé | **`\LogicException`** | `Result::failure(...)->value()` |

---

## 7. Conséquences & Stratégie de tests

### Conséquences positives
- Contrats explicites de bout en bout (Smart Constructors + Railway Oriented Programming) sans aucune erreur PHPStan dans la baseline.
- `Result` utilisable aussi bien pour des Value Objects que pour des scalaires, DTOs ou services de domaine retournant des erreurs métier typées (Enums).
- Possibilité de remonter **toutes** les erreurs de validation simultanément à l'API ou au formulaire via `Result::combine()`.

### Points de vigilance
- **Discipline d'appel** : ne jamais appeler `->value()` sans avoir vérifié `isSuccess()` ou utilisé `match()` / `valueOrThrow()` (une règle PHPStan custom ou une revue de code peut l'imposer ; en API, préférer `valueOrThrow()` mappé en HTTP `422 Unprocessable Entity`).
- **Ne pas abuser de `Result` partout** : le réserver aux opérations dont l'échec est **attendu et recouvrable** (parsing, règles métier). Les opérations techniques (SQL, réseau) restent sur des exceptions.

### Stratégie de tests
- **Tests unitaires de `Result`** : couvrir `success` (y compris `null` et scalaires !), `failure` (y compris erreurs non-`Throwable`), `value`/`error` sur mauvais état (`\LogicException`), `valueOr`, `valueOrThrow` (avec et sans `$exceptionFactory`), `map`, `flatMap` (chaînage succès→succès, succès→échec, court-circuit échec), `mapError`, `match`, `tap`, et `combine` (tout succès, échec partiel, échecs multiples accumulés).
- **Tests unitaires des Value Objects** : vérifier que les DataProviders utilisent bien les paramètres `$input` / `$expected` *(corrige le bug découvert dans `EmailTest::testCreateWithValidMultibyteEmails()` où les paramètres du DataProvider étaient ignorés au profit d'une chaîne codée en dur !)*, et tester les espaces en début/fin sur `Email`.
- **Mutation Testing (Infection)** : `Result` et `AbstractStringValueObject` sont au cœur du Domaine/SharedUtility — viser un **MSI ≥ 95 %** dessus.

---

## Annexe : Audit des écarts dans `blueprint_old`

| # | Fichier dans `blueprint_old` | Écart / Bug constaté | Correction v2 |
|---|---|---|---|
| **1** | [Result.php](file:///home/sferey/blueprint_old/src/Business/Shared/Utility/Result.php) | `?object $value` et `?\Throwable $error` en conflit avec `@template TValue` (9 erreurs ignorées dans `phpstan-baseline.neon`) ; pas `readonly` ; sentinelle `null === $this->error`. | `final readonly class Result` avec `bool $isSuccess`, `mixed $value`, `mixed $error` et `@template-covariant`. |
| **2** | [ValidatedValueObjectTrait.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/ValidatedValueObjectTrait.php) & [AbstractStringValueObject.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/AbstractStringValueObject.php) | `create(...$args)` variadique non typé → perte d'analyse statique et `Unsafe usage of new static()`. | `final public static function create(string $value): Result` + `final protected function __construct(public string $value)`. |
| **3** | [Email.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/Email.php) | `validateString()` fait `mb_strtolower(mb_trim($email))`, mais `__construct()` oublie `mb_trim()` ; `@throws InvalidValueObjectDataException` trompeur. | Méthode `normalize()` unique partagée entre validation et construction ; doc cohérente sur `ValidationException`. |
| **4** | [EmailTest.php](file:///home/sferey/blueprint_old/tests/Business/Shared/Domain/ValueObject/EmailTest.php#L31-L39) | `testCreateWithValidMultibyteEmails(string $input, string $expected)` ignore `$input` et `$expected` et teste 5 fois la chaîne codée en dur `'ŞȲṂḞƠŇŸ@example.com'`. | Utiliser `$input` et `$expected` dans le test. |
| **5** | [GreetingCollectionProvider.php](file:///home/sferey/blueprint_old/src/Business/Contexts/Greeting/Infrastructure/ApiPlatform/State/Provider/GreetingCollectionProvider.php#L39) | Appelle `Email::create($author)->value()` sans vérifier `isFailure()` → provoque une `500 LogicException` si `?author=invalid`. | Utiliser `match()` ou `valueOrThrow()` converti en `400 Bad Request` / `422 Unprocessable Entity`. |
| **6** | [ValueObjectInterface.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/ValueObjectInterface.php) | Impose `__toArray()` et `fromArray()` sur **tous** les VOs, obligeant `AbstractUid::fromArray()` à lever une `\LogicException` (violation du principe de substitution de Liskov / ISP). | Scinder `ValueObjectInterface` (minimal : `equals()`) d'une interface optionnelle `ArraySerializableInterface` pour les VOs qui le supportent réellement. |

---

## Références dans le projet historique (`blueprint_old`)

- [Result.php](file:///home/sferey/blueprint_old/src/Business/Shared/Utility/Result.php) & [ResultTest.php](file:///home/sferey/blueprint_old/tests/Business/Shared/Utility/ResultTest.php)
- [ValueObjectInterface.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/ValueObjectInterface.php)
- [ValidatedValueObjectTrait.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/ValidatedValueObjectTrait.php)
- [AbstractStringValueObject.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/AbstractStringValueObject.php) & [AbstractStringValueObjectTest.php](file:///home/sferey/blueprint_old/tests/Business/Shared/Domain/ValueObject/AbstractStringValueObjectTest.php)
- [Email.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/Email.php) & [EmailTest.php](file:///home/sferey/blueprint_old/tests/Business/Shared/Domain/ValueObject/EmailTest.php)
- [PhoneNumber.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/ValueObject/PhoneNumber.php) & [PhoneNumberTest.php](file:///home/sferey/blueprint_old/tests/Business/Shared/Domain/ValueObject/PhoneNumberTest.php)
- [ValidationException.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/Exception/ValidationException.php) & [InvalidValueObjectDataException.php](file:///home/sferey/blueprint_old/src/Business/Shared/Domain/Exception/InvalidValueObjectDataException.php)
- [CreateGreetingHandler.php](file:///home/sferey/blueprint_old/src/Business/Contexts/Greeting/Application/Command/CreateGreetingHandler.php) & [GreetingCollectionProvider.php](file:///home/sferey/blueprint_old/src/Business/Contexts/Greeting/Infrastructure/ApiPlatform/State/Provider/GreetingCollectionProvider.php)
