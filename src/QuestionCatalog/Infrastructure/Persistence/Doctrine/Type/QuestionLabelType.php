<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type;

use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectStringType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectStringType<QuestionLabel>
 */
#[AsDbalType(name: self::NAME)]
final class QuestionLabelType extends AbstractValueObjectStringType
{
    public const string NAME = 'question_label';

    protected function getValueObjectClass(): string
    {
        return QuestionLabel::class;
    }

    protected function getDefaultLength(): int
    {
        return QuestionLabel::MAX_LENGTH;
    }
}
