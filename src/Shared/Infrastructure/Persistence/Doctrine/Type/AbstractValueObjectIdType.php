<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\ValueObject\AbstractUid;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;

/**
 * @template TId of AbstractUid
 */
abstract class AbstractValueObjectIdType extends Type
{
    /**
     * @return class-string<TId>
     */
    abstract protected function getValueObjectClass(): string;

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getGuidTypeDeclarationSQL($column);
    }

    /**
     * @return TId|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?AbstractUid
    {
        if (null === $value) {
            return null;
        }

        $voClass = $this->getValueObjectClass();

        if ($value instanceof $voClass) {
            return $value;
        }

        if (!\is_string($value)) {
            throw InvalidType::new($value, static::class, ['null', 'string', $voClass]);
        }

        try {
            return $voClass::fromString($value);
        } catch (\Throwable $e) {
            throw ValueNotConvertible::new($value, $voClass, $e->getMessage(), $e);
        }
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $voClass = $this->getValueObjectClass();

        if ($value instanceof $voClass) {
            return $value->toString();
        }

        if (\is_string($value)) {
            try {
                return $voClass::fromString($value)->toString();
            } catch (\Throwable $e) {
                throw ValueNotConvertible::new($value, static::class, $e->getMessage(), $e);
            }
        }

        throw InvalidType::new($value, static::class, ['null', 'string', $voClass]);
    }
}
