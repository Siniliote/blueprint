<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

use App\QuestionCatalog\Domain\ValueObject\ThemeId;

final class QuestionThemeNotFoundException extends \DomainException
{
    public static function withId(ThemeId $id): self
    {
        return new self(sprintf('Question theme "%s" not found.', $id->toString()));
    }
}
