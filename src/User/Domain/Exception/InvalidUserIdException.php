<?php

declare(strict_types=1);

namespace App\User\Domain\Exception;

use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

#[WithHttpStatus(400)]
final class InvalidUserIdException extends \DomainException
{
    public static function fromString(string $value): self
    {
        return new self(sprintf('Invalid user ID "%s".', $value));
    }
}
