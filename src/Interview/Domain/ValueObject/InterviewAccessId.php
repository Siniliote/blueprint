<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidInterviewAccessIdException;
use App\Shared\Domain\ValueObject\AggregateRootId;

final readonly class InterviewAccessId extends AggregateRootId
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidInterviewAccessIdException::fromString($value, $previous);
    }
}
