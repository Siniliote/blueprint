<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InvalidInterviewPeriodException extends \DomainException
{
    public static function empty(): self
    {
        return new self('Interview period cannot be empty.');
    }

    public static function tooLong(int $actualLength, int $maxLength): self
    {
        return new self(sprintf('Interview period length (%d) exceeds maximum length of %d characters.', $actualLength, $maxLength));
    }
}
