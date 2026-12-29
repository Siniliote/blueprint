<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

final class InterviewAccessAuthenticationFailedException extends \DomainException
{
    public static function invalidCredentials(): self
    {
        return new self('Invalid interview access credentials.');
    }
}
