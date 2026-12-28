<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

final class InvalidThemeNameException extends \DomainException
{
    public static function empty(): self
    {
        return new self('Question theme name cannot be empty.');
    }

    public static function tooLong(int $actualLength, int $maxLength): self
    {
        return new self(sprintf('Question theme name length (%d) exceeds maximum length of %d characters.', $actualLength, $maxLength));
    }
}
