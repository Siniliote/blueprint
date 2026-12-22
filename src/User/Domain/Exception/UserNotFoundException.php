<?php

declare(strict_types=1);

namespace App\User\Domain\Exception;

use App\User\Domain\ValueObject\UserId;

final class UserNotFoundException extends \DomainException
{
    public static function withId(UserId $id): self
    {
        return new self(sprintf('User "%s" not found.', $id->toString()));
    }
}
