<?php

declare(strict_types=1);

namespace App\Interview\Domain\Exception;

use App\Interview\Domain\ValueObject\InterviewId;

final class InterviewNotFoundException extends \DomainException
{
    public static function withId(InterviewId $id): self
    {
        return new self(sprintf('Interview "%s" not found.', $id->toString()));
    }
}
