<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidInterviewEntryIdException;
use App\Shared\Domain\ValueObject\AbstractUid;

final readonly class InterviewQuestionEntryId extends AbstractUid
{
    protected static function invalidException(string $value, \Throwable $previous): \DomainException
    {
        return InvalidInterviewEntryIdException::fromString($value, $previous);
    }
}
