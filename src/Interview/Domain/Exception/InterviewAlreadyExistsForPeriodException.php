<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\InterviewPeriod;

final class InterviewAlreadyExistsForPeriodException extends \DomainException
{
    public static function forCollaboratorAndPeriod(CollaboratorId $collaboratorId, InterviewPeriod $period): self
    {
        return new self(sprintf(
            'An interview for collaborator "%s" and period "%s" already exists.',
            $collaboratorId->toString(),
            $period->toString(),
        ));
    }
}
