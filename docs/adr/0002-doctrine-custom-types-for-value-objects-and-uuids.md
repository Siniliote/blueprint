# ADR-0002: Auto-Configured Doctrine DBAL 4 Types for Value Objects and UUIDs

* **Status**: Accepted
* **Date**: 2026-12-23
* **Target stack**: PHP 8.5, Symfony 8.2, DoctrineBundle 3.4, Doctrine DBAL 4, Doctrine ORM 3, PostgreSQL 16

## Context

In this pragmatic DDD architecture enforced by PHPArkitect:

1. Domain entities manipulate strongly typed Value Objects (`UserId`, `Email`) rather than raw strings.
2. Aggregate root identifiers use **UUIDv7** (time-ordered, B-Tree index friendly) backed by `Symfony\Component\Uid\Uuid` (pragmatically allowed in Domain by `phparkitect.php`).
3. Manually registering every custom DBAL type in `config/packages/doctrine.yaml` creates central configuration boilerplate across Bounded Contexts.
4. Doctrine DBAL 4 removes `Type::getName()` and `Type::requiresSQLCommentHint()`, and replaces `ConversionException::conversionFailed()` with typed exceptions (`InvalidType`, `ValueNotConvertible`).

## Decision

We adopt a three-part design built on native DoctrineBundle 3.4 features:

1. **Native auto-registration with `#[AsDbalType]`**:
   DoctrineBundle 3.4 ships `Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType` and `RegisterDbalTypePass`, which automatically register tagged DBAL types with preloading and conflict detection.
   No custom `#[AsDoctrineType]` attribute, `CompilerPass`, or `doctrine.yaml` entries are needed.
2. **Shared Domain Value Object base classes** (`src/Shared/Domain/ValueObject/`):
   * `AbstractStringValueObject`: immutable base for normalized and validated string Value Objects (`fromString()`, `toString()`, `equals()`).
   * `AbstractUid` and `AggregateRootId`: immutable UUIDv7 base wrapping `Symfony\Component\Uid\Uuid` (`generate()`, `fromUuid()`, `fromString()`, `toUuid()`, `toString()`, `equals()`).
   * Concrete Value Objects in each Bounded Context remain `final readonly` (enforced by PHPArkitect).
3. **DBAL 4 generic base types** (`src/Shared/Infrastructure/Persistence/Doctrine/Type/`):
   * `AbstractValueObjectStringType<TVo>`: uses `getDefaultLength()` and `getStringTypeDeclarationSQL()`, converts via `$voClass::fromString()`, throws `InvalidType` / `ValueNotConvertible`.
   * `AbstractValueObjectIdType<TId>`: uses `getGuidTypeDeclarationSQL()` (native 16-byte `UUID` on PostgreSQL, `CHAR(36)` on SQLite/MySQL) with canonical RFC 4122 strings.
   * Stateless hydration: no DBAL middleware or static global state is required.

## Layout

```text
src/
├── Shared/
│   ├── Domain/ValueObject/
│   │   ├── AbstractStringValueObject.php
│   │   ├── AbstractUid.php
│   │   └── AggregateRootId.php
│   └── Infrastructure/Persistence/Doctrine/Type/
│       ├── AbstractValueObjectStringType.php
│       └── AbstractValueObjectIdType.php
└── User/
    ├── Domain/
    │   ├── Entity/User.php                  # #[ORM\Column(type: 'user_id')] / #[ORM\Column(type: 'email')]
    │   └── ValueObject/
    │       ├── UserId.php                   # final readonly class UserId extends AggregateRootId
    │       └── Email.php                    # final readonly class Email extends AbstractStringValueObject
    └── Infrastructure/Persistence/Doctrine/Type/
        ├── UserIdType.php                   # #[AsDbalType(name: self::NAME)]
        └── EmailType.php                    # #[AsDbalType(name: self::NAME)]
```

Note: Domain entities reference type names as string literals (`'user_id'`, `'email'`) rather than `UserIdType::NAME` so Domain never depends on Infrastructure.

## How to Add a New Persistent Value Object

1. Create a `final readonly` Value Object extending `AbstractStringValueObject` or `AggregateRootId` in `src/<Context>/Domain/ValueObject/`.
2. Create a `final` Doctrine type extending `AbstractValueObjectStringType` or `AbstractValueObjectIdType` in `src/<Context>/Infrastructure/Persistence/Doctrine/Type/` annotated with `#[AsDbalType(name: self::NAME)]`.
3. Reference the type name in `#[ORM\Column(type: '...')]` and generate the migration with `castor sf doctrine:migrations:diff`.
4. Add isolated unit tests for the type (`getSQLDeclaration`, `convertToPHPValue`, `convertToDatabaseValue`, `InvalidType`, `ValueNotConvertible`).

## Consequences

* Adding a new persistent Value Object requires ~15 lines in Infrastructure and zero changes to `doctrine.yaml` or `Kernel.php`.
* PostgreSQL stores aggregate IDs as native `UUID` columns while Domain entities hold typed `UserId` and `Email` instances directly.
* Unit tests instantiate DBAL types directly without mutating the global `Type::addType()` registry; a Kernel integration test (`DoctrineCustomTypesRegistrationTest`) verifies auto-registration.
