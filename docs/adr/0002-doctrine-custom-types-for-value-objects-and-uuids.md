# ADR-0002 : Types Doctrine DBAL 4 autoconfigurés pour les Value Objects et UUID

* **Statut** : Accepté
* **Date** : 2026-12-23
* **Stack cible** : PHP 8.5, Symfony 8.2, DoctrineBundle 3.4, Doctrine DBAL 4, Doctrine ORM 3, PostgreSQL 16

## Contexte

Dans cette architecture DDD pragmatique vérifiée par PHPArkitect :

1. Les entités Domaine manipulent des Value Objects fortement typés (`UserId`, `Email`) plutôt que des chaînes brutes.
2. Les identifiants d'agrégats utilisent **UUIDv7** (ordonnés dans le temps, adaptés aux index B-Tree) basés sur `Symfony\Component\Uid\Uuid` (autorisé de manière pragmatique dans Domain par `phparkitect.php`).
3. Enregistrer manuellement chaque type DBAL personnalisé dans `config/packages/doctrine.yaml` crée de la configuration centrale répétitive entre les Bounded Contexts.
4. Doctrine DBAL 4 supprime `Type::getName()` et `Type::requiresSQLCommentHint()`, et remplace `ConversionException::conversionFailed()` par des exceptions typées (`InvalidType`, `ValueNotConvertible`).

## Décision

Nous adoptons une conception en trois volets basée sur les fonctionnalités natives de DoctrineBundle 3.4 :

1. **Auto-enregistrement natif avec `#[AsDbalType]`** :
   DoctrineBundle 3.4 fournit `Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType` et `RegisterDbalTypePass`, qui enregistrent automatiquement les types DBAL tagués avec préchargement et détection de conflits.
   Aucun attribut personnalisé `#[AsDoctrineType]`, aucun `CompilerPass` ni aucune entrée dans `doctrine.yaml` ne sont nécessaires.
2. **Classes de base Value Object partagées dans Domain** (`src/Shared/Domain/ValueObject/`) :
   * `AbstractStringValueObject` : base immuable pour les Value Objects chaîne normalisés et validés (`fromString()`, `toString()`, `equals()`).
   * `AbstractUid` et `AggregateRootId` : base UUIDv7 immuable encapsulant `Symfony\Component\Uid\Uuid` (`generate()`, `fromUuid()`, `fromString()`, `toUuid()`, `toString()`, `equals()`).
   * Les Value Objects concrets dans chaque Bounded Context restent `final readonly` (vérifié par PHPArkitect).
3. **Types génériques de base DBAL 4** (`src/Shared/Infrastructure/Persistence/Doctrine/Type/`) :
   * `AbstractValueObjectStringType<TVo>` : utilise `getDefaultLength()` et `getStringTypeDeclarationSQL()`, convertit via `$voClass::fromString()`, lève `InvalidType` / `ValueNotConvertible`.
   * `AbstractValueObjectIdType<TId>` : utilise `getGuidTypeDeclarationSQL()` (`UUID` natif sur 16 octets dans PostgreSQL, `CHAR(36)` sur SQLite/MySQL) avec chaînes canoniques RFC 4122.
   * Hydratation sans état : aucun middleware DBAL ni état global statique n'est requis.

## Organisation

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

Note : les entités Domaine référencent les noms de types par chaînes littérales (`'user_id'`, `'email'`) plutôt que par `UserIdType::NAME` afin que Domain ne dépende jamais d'Infrastructure.

## Comment ajouter un nouveau Value Object persistant

1. Créer un Value Object `final readonly` étendant `AbstractStringValueObject` ou `AggregateRootId` dans `src/<Context>/Domain/ValueObject/`.
2. Créer un type Doctrine `final` étendant `AbstractValueObjectStringType` ou `AbstractValueObjectIdType` dans `src/<Context>/Infrastructure/Persistence/Doctrine/Type/` annoté avec `#[AsDbalType(name: self::NAME)]`.
3. Référencer le nom du type dans `#[ORM\Column(type: '...')]` et générer la migration avec `castor sf doctrine:migrations:diff`.
4. Ajouter des tests unitaires isolés pour le type (`getSQLDeclaration`, `convertToPHPValue`, `convertToDatabaseValue`, `InvalidType`, `ValueNotConvertible`).

## Conséquences

* Ajouter un nouveau Value Object persistant nécessite environ 15 lignes dans Infrastructure et aucune modification de `doctrine.yaml` ou `Kernel.php`.
* PostgreSQL stocke les identifiants d'agrégats en colonnes `UUID` natives tandis que les entités Domaine manipulent directement des instances typées `UserId` et `Email`.
* Les tests unitaires instancient les types DBAL directement sans modifier le registre global `Type::addType()` ; un test d'intégration Kernel (`DoctrineCustomTypesRegistrationTest`) vérifie l'auto-enregistrement.
