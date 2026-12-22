<?php

declare(strict_types=1);

namespace App\User\Domain\Exception;

use App\User\Domain\ValueObject\Email;

final class UserEmailAlreadyExistsException extends \DomainException
{
    public static function withEmail(Email $email): self
    {
        return new self(sprintf('A user with email "%s" already exists.', $email->toString()));
    }
}
