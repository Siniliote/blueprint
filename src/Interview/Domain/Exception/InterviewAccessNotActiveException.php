<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;

final class InterviewAccessNotActiveException extends \DomainException
{
    public static function forInterview(InterviewId $interviewId): self
    {
        return new self(sprintf('Interview "%s" does not have an active access.', $interviewId->toString()));
    }

    public static function withStatus(InterviewId $interviewId, InterviewAccessStatus $status): self
    {
        return new self(sprintf(
            'Interview "%s" access is not active (current status: "%s").',
            $interviewId->toString(),
            $status->value,
        ));
    }
}
