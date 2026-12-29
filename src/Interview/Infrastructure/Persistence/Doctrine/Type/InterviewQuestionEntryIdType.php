<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<InterviewQuestionEntryId>
 */
#[AsDbalType(name: self::NAME)]
final class InterviewQuestionEntryIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'interview_question_entry_id';

    protected function getValueObjectClass(): string
    {
        return InterviewQuestionEntryId::class;
    }
}
