<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<InterviewAccessId>
 */
#[AsDbalType(name: self::NAME)]
final class InterviewAccessIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'interview_access_id';

    protected function getValueObjectClass(): string
    {
        return InterviewAccessId::class;
    }
}
