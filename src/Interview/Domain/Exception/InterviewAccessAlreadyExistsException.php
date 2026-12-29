<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\InterviewId;

final class InterviewAccessAlreadyExistsException extends \DomainException
{
    public static function forInterview(InterviewId $interviewId): self
    {
        return new self(sprintf(
            'An access already exists for interview "%s". Use regenerate to replace it.',
            $interviewId->toString(),
        ));
    }
}
