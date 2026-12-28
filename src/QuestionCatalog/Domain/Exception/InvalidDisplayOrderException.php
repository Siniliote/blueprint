<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Exception;

final class InvalidDisplayOrderException extends \DomainException
{
    public static function negative(int $value): self
    {
        return new self(sprintf('Display order must be greater than or equal to 0, got %d.', $value));
    }
}
