<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use App\User\Domain\ValueObject\UserId;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<UserId>
 */
#[AsDbalType(name: self::NAME)]
final class UserIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'user_id';

    protected function getValueObjectClass(): string
    {
        return UserId::class;
    }
}
