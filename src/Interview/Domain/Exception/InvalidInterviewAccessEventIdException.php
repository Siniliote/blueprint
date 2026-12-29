<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InvalidInterviewAccessEventIdException extends \DomainException
{
    public static function fromString(string $value, ?\Throwable $previous = null): self
    {
        return new self(sprintf('Invalid interview access event ID "%s".', $value), previous: $previous);
    }
}
