<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectStringType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectStringType<AccessTokenHash>
 */
#[AsDbalType(name: self::NAME)]
final class AccessTokenHashType extends AbstractValueObjectStringType
{
    public const string NAME = 'access_token_hash';

    protected function getValueObjectClass(): string
    {
        return AccessTokenHash::class;
    }

    protected function getDefaultLength(): int
    {
        return AccessTokenHash::LENGTH;
    }
}
