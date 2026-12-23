<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\ValueObject\AbstractStringValueObject;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;

/**
 * @template TVo of AbstractStringValueObject
 */
abstract class AbstractValueObjectStringType extends Type
{
    /**
     * @return class-string<TVo>
     */
    abstract protected function getValueObjectClass(): string;

    protected function getDefaultLength(): ?int
    {
        return null;
    }

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        if (!isset($column['length']) && null !== ($defaultLength = $this->getDefaultLength())) {
            $column['length'] = $defaultLength;
        }

        return $platform->getStringTypeDeclarationSQL($column);
    }

    /**
     * @return TVo|null
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?AbstractStringValueObject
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

        $result = $voClass::create($value);

        if ($result->isFailure()) {
            $error = $result->error();

            throw ValueNotConvertible::new($value, $voClass, $error->getMessage(), $error);
        }

        return $result->value();
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        $voClass = $this->getValueObjectClass();

        if (!$value instanceof $voClass) {
            throw InvalidType::new($value, static::class, ['null', $voClass]);
        }

        return $value->toString();
    }
}
