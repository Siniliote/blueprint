<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidInterviewAccessSessionIdException;
use App\Shared\Domain\ValueObject\AbstractUid;

final readonly class InterviewAccessSessionId extends AbstractUid
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidInterviewAccessSessionIdException::fromString($value, $previous);
    }
}
