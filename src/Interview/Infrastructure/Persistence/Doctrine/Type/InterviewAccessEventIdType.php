<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<InterviewAccessEventId>
 */
#[AsDbalType(name: self::NAME)]
final class InterviewAccessEventIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'interview_access_event_id';

    protected function getValueObjectClass(): string
    {
        return InterviewAccessEventId::class;
    }
}
