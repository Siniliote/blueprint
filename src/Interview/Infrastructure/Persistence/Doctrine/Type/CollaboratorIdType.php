<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<CollaboratorId>
 */
#[AsDbalType(name: self::NAME)]
final class CollaboratorIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'collaborator_id';

    protected function getValueObjectClass(): string
    {
        return CollaboratorId::class;
    }
}
