<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidInterviewAccessEventIdException;
use App\Shared\Domain\ValueObject\AbstractUid;

final readonly class InterviewAccessEventId extends AbstractUid
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidInterviewAccessEventIdException::fromString($value, $previous);
    }
}
