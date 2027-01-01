<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewStatus;

final class InterviewNotEditableException extends \DomainException
{
    public static function withStatus(InterviewId $interviewId, InterviewStatus $status): self
    {
        return new self(sprintf(
            'Interview "%s" is not editable for collaborator preparation in status "%s".',
            $interviewId->toString(),
            $status->value,
        ));
    }
}
