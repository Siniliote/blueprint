<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<InterviewAccessSessionId>
 */
#[AsDbalType(name: self::NAME)]
final class InterviewAccessSessionIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'interview_access_session_id';

    protected function getValueObjectClass(): string
    {
        return InterviewAccessSessionId::class;
    }
}
