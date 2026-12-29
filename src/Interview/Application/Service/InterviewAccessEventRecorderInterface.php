<?php

declare(strict_types=1);

namespace App\Interview\Application\Service;

use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewId;

interface InterviewAccessEventRecorderInterface
{
    /**
     * @param array<string, scalar|null> $metadata
     */
    public function record(
        InterviewAccessEventType $type,
        ?InterviewId $interviewId,
        \DateTimeImmutable $occurredAt,
        ?string $actorIdentifier,
        ?string $actorRole,
        array $metadata = [],
    ): void;
}
