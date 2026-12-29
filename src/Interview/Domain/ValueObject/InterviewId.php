<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidInterviewIdException;
use App\Shared\Domain\ValueObject\AggregateRootId;

final readonly class InterviewId extends AggregateRootId
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidInterviewIdException::fromString($value, $previous);
    }
}
