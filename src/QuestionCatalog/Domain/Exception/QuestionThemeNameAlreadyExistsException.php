<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

use App\QuestionCatalog\Domain\ValueObject\ThemeName;

final class QuestionThemeNameAlreadyExistsException extends \DomainException
{
    public static function withName(ThemeName $name): self
    {
        return new self(sprintf('A question theme with name "%s" already exists.', $name->toString()));
    }
}
