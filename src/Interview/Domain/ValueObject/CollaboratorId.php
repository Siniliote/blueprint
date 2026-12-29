<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidCollaboratorIdException;
use App\Shared\Domain\ValueObject\AggregateRootId;

final readonly class CollaboratorId extends AggregateRootId
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidCollaboratorIdException::fromString($value, $previous);
    }
}
