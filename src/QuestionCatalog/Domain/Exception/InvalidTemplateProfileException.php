<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

final class InvalidTemplateProfileException extends \DomainException
{
    public static function fromString(string $value): self
    {
        return new self(sprintf('Invalid template profile "%s". Expected "BACK" or "FRONT".', $value));
    }
}
