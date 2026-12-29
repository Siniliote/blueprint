<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectStringType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectStringType<CollaboratorName>
 */
#[AsDbalType(name: self::NAME)]
final class CollaboratorNameType extends AbstractValueObjectStringType
{
    public const string NAME = 'collaborator_name';

    protected function getValueObjectClass(): string
    {
        return CollaboratorName::class;
    }

    protected function getDefaultLength(): int
    {
        return CollaboratorName::MAX_LENGTH;
    }
}
