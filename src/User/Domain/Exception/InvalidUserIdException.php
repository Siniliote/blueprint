<?php

declare(strict_types=1);

namespace App\User\Domain\Exception;

final class InvalidUserIdException extends \DomainException
{
    public static function fromString(string $value, ?\Throwable $previous = null): self
    {
        return new self(sprintf('Invalid user ID "%s".', $value), previous: $previous);
    }
}
