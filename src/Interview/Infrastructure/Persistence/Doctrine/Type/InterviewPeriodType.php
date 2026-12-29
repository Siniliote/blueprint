<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectStringType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectStringType<InterviewPeriod>
 */
#[AsDbalType(name: self::NAME)]
final class InterviewPeriodType extends AbstractValueObjectStringType
{
    public const string NAME = 'interview_period';

    protected function getValueObjectClass(): string
    {
        return InterviewPeriod::class;
    }

    protected function getDefaultLength(): int
    {
        return InterviewPeriod::MAX_LENGTH;
    }
}
