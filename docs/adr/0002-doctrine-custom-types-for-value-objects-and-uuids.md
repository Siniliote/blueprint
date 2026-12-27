# ADR-0002 : Types Doctrine DBAL 4 autoconfigurés pour les Value Objects et UUID

**Statut** : Accepté<br>
**Date** : 2026-12-23<br>
**Stack cible** : PHP 8.5, Symfony 8.2, DoctrineBundle 3.4, Doctrine DBAL 4, Doctrine ORM 3.8, PostgreSQL 16<br>
**Couches impactées** : `Shared/Domain/ValueObject`, `Shared/Infrastructure/Persistence/Doctrine/Type`, `*/Domain`, `*/Infrastructure/Persistence/Doctrine/Type`<br>
**ADR liés** :

- [ADR-0003 : Séparation des responsabilités Lecture/Écriture (CQRS) et Événements de Domaine](0003-cqrs-and-domain-events-architecture.md)
- [ADR-0004 : Gestion explicite des erreurs (Result) et Value Objects validés](0004-functional-error-handling-result-and-validated-value-objects.md)

---

## 1. Contexte et problème

Dans cette architecture DDD vérifiée par PHPArkitect :

- Les entités Domaine manipulent des Value Objects fortement typés (`UserId`, `Email`) plutôt que des chaînes brutes.
- Les identifiants d'agrégats utilisent **UUIDv7** (ordonnés dans le temps et adaptés aux index B-Tree) via `Symfony\Component\Uid\Uuid`, autorisé dans Domain par `phparkitect.php`.
- Déclarer manuellement chaque type DBAL dans `config/packages/doctrine.yaml` crée une configuration centrale répétitive entre les Bounded Contexts.
- Doctrine DBAL 4 supprime `Type::getName()` et `Type::requiresSQLCommentHint()`, et remplace `ConversionException::conversionFailed()` par des exceptions typées (`InvalidType`, `ValueNotConvertible`).

---

## 2. Décision

Nous adoptons une conception en trois volets basée sur DoctrineBundle 3.4 :

### 2.1. Auto-enregistrement natif avec `#[AsDbalType]`

DoctrineBundle 3.4 fournit `Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType` et `RegisterDbalTypePass`, qui enregistrent automatiquement les types DBAL annotés avec préchargement et détection de conflits. Aucun attribut personnalisé, `CompilerPass` ni entrée dans `doctrine.yaml` ne sont nécessaires.

### 2.2. Cycle de conversion Domain / DBAL 4 / PostgreSQL

```mermaid
flowchart LR
    Domain["Domain\nUserId / Email\n(final readonly)"] -->|"toString()"| Type["Infrastructure DBAL 4\nUserIdType / EmailType\n#[AsDbalType]"]
    Type -->|"fromString() / fromPersistence()"| Domain
    Type <-- "UUID (16 octets) / VARCHAR" --> PG[("PostgreSQL 16")]
```

### 2.3. Classes de base partagées

| Couche | Classe de base | Rôle | Stockage SQL / Exceptions |
| --- | --- | --- | --- |
| Domain (`src/Shared/Domain/ValueObject/`) | `AbstractStringValueObject` | Base immuable pour les Value Objects chaîne normalisés et validés (`create()`, `fromString()`, `fromPersistence()`, `toString()`, `equals()`). | `final readonly` sur chaque classe concrète (vérifié par PHPArkitect). |
| Domain (`src/Shared/Domain/ValueObject/`) | `AbstractUid` / `AggregateRootId` | Base UUIDv7 immuable encapsulant `Symfony\Component\Uid\Uuid` (`generate()`, `fromUuid()`, `fromString()`, `toUuid()`, `toString()`, `equals()`). | `final readonly` sur chaque classe concrète. |
| Infrastructure (`src/Shared/Infrastructure/Persistence/Doctrine/Type/`) | `AbstractValueObjectStringType<TVo>` | Convertit une valeur stockée via `$voClass::fromPersistence()` sans relancer la validation métier, afin qu'un durcissement des règles ne casse pas l'hydratation de lignes historiques. | `getStringTypeDeclarationSQL()` (`getDefaultLength()`), lève `InvalidType`. |
| Infrastructure (`src/Shared/Infrastructure/Persistence/Doctrine/Type/`) | `AbstractValueObjectIdType<TId>` | Convertit un identifiant UUIDv7 via `$idClass::fromString()` en représentation canonique RFC 4122 sans middleware DBAL. | `getGuidTypeDeclarationSQL()` (`UUID` natif 16 octets sur PostgreSQL, `CHAR(36)` sur SQLite/MySQL), lève `InvalidType` / `ValueNotConvertible`. |

!!! note "Isolation Domain / Infrastructure"
    Les entités Domaine référencent les noms de types par chaînes littérales (`'user_id'`, `'email'`) plutôt que par `UserIdType::NAME` afin que la couche Domain ne dépende jamais d'Infrastructure.

---

## 3. Conséquences

### Positives

- Ajouter un nouveau Value Object persistant représente environ 15 lignes dans Infrastructure et aucune modification de `doctrine.yaml` ou `Kernel.php`.
- PostgreSQL stocke les identifiants d'agrégats en colonnes `UUID` natives tandis que les entités Domaine manipulent des instances typées (`UserId`, `Email`).
- Les tests unitaires instancient les types DBAL directement sans modifier le registre global `Type::addType()` ; un test d'intégration Kernel (`DoctrineCustomTypesRegistrationTest`) vérifie l'auto-enregistrement.

### Négatives / Coûts

- Chaque Value Object persistant demande une classe Type dédiée dans la couche Infrastructure de son Bounded Context.

### Risques et mitigations

- **Divergence entre le nom littéral dans `#[ORM\Column(type: '...')]` et `#[AsDbalType(name: ...)]`** : détectée dès la validation du schéma Doctrine (`castor console doctrine:schema:validate`, incluse dans `castor qa:fast`) et par `DoctrineCustomTypesRegistrationTest`.

---

## 4. Alternatives envisagées

- **`#[ORM\Embeddable]` Doctrine** : rejeté pour les Value Objects scalaires et les identifiants car il impose des colonnes préfixées et ne permet pas d'utiliser directement un Value Object comme clé primaire `UUID` native.
- **Déclaration manuelle dans `config/packages/doctrine.yaml` ou `CompilerPass` personnalisé** : rejetée car DoctrineBundle 3.4 fournit `#[AsDbalType]` nativement avec détection de conflits.

---

## 5. Ajouter un nouveau Value Object persistant

1. Créer un Value Object `final readonly` étendant `AbstractStringValueObject` ou `AggregateRootId` dans `src/<Context>/Domain/ValueObject/`.
2. Créer un type Doctrine `final` étendant `AbstractValueObjectStringType` ou `AbstractValueObjectIdType` dans `src/<Context>/Infrastructure/Persistence/Doctrine/Type/`, annoté avec `#[AsDbalType(name: self::NAME)]`.
3. Référencer le nom du type dans `#[ORM\Column(type: '...')]` et générer la migration avec `castor sf doctrine:migrations:diff`.
4. Ajouter des tests unitaires isolés pour le type (`getSQLDeclaration`, `convertToPHPValue`, `convertToDatabaseValue`, cas d'erreurs `InvalidType` / `ValueNotConvertible`).

---

## Références dans le dépôt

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
