<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

use App\Shared\Domain\ValueObject\AggregateRootId;
use App\User\Domain\Exception\InvalidUserIdException;

final readonly class UserId extends AggregateRootId
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidUserIdException::fromString($value, $previous);
    }
}
