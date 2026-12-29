<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

final class InvalidThemeIdException extends \DomainException
{
    public static function fromString(string $value, ?\Throwable $previous = null): self
    {
        return new self(sprintf('Invalid question theme ID "%s".', $value), previous: $previous);
    }
}
