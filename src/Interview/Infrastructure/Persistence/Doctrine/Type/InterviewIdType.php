<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<InterviewId>
 */
#[AsDbalType(name: self::NAME)]
final class InterviewIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'interview_id';

    protected function getValueObjectClass(): string
    {
        return InterviewId::class;
    }
}
