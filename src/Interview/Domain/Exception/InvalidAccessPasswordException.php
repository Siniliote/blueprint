<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InvalidAccessPasswordException extends \DomainException
{
    public static function empty(): self
    {
        return new self('Access password cannot be empty or contain only whitespace.');
    }

    public static function tooShort(int $actualLength, int $minLength): self
    {
        return new self(sprintf('Access password length (%d) is below minimum length of %d characters.', $actualLength, $minLength));
    }

    public static function tooLong(int $actualLength, int $maxLength): self
    {
        return new self(sprintf('Access password length (%d) exceeds maximum length of %d characters.', $actualLength, $maxLength));
    }
}
