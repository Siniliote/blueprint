<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type;

use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AbstractValueObjectStringType;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;

/**
 * @extends AbstractValueObjectStringType<ThemeName>
 */
#[AsDbalType(name: self::NAME)]
final class ThemeNameType extends AbstractValueObjectStringType
{
    public const string NAME = 'theme_name';

    protected function getValueObjectClass(): string
    {
        return ThemeName::class;
    }

    protected function getDefaultLength(): int
    {
        return ThemeName::MAX_LENGTH;
    }
}
