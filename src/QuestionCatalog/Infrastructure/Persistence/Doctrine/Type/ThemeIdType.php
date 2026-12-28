<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type;

use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectIdType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectIdType<ThemeId>
 */
#[AsDbalType(name: self::NAME)]
final class ThemeIdType extends AbstractValueObjectIdType
{
    public const string NAME = 'question_theme_id';

    protected function getValueObjectClass(): string
    {
        return ThemeId::class;
    }
}
