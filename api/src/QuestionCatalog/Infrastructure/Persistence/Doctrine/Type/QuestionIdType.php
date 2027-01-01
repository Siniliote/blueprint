<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type;

use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<QuestionId>
 */
#[AsDbalType(name: self::NAME)]
final class QuestionIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'question_id';

    protected function getValueObjectClass(): string
    {
        return QuestionId::class;
    }
}
