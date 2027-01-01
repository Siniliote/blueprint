<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InvalidInterviewAccessSessionIdException extends \DomainException
{
    public static function fromString(string $value, ?\Throwable $previous = null): self
    {
        return new self(sprintf('Invalid interview access session ID "%s".', $value), previous: $previous);
    }
}
