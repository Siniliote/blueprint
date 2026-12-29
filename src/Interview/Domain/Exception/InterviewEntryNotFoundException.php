<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;

final class InterviewEntryNotFoundException extends \DomainException
{
    public static function withId(InterviewQuestionEntryId $entryId): self
    {
        return new self(sprintf('Interview question entry "%s" not found.', $entryId->toString()));
    }
}
