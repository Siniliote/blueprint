<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\InterviewAccessEventType;

/** @api */
final readonly class InterviewAccessEventView
{
    /**
     * @param array<string, scalar|null> $metadata
     */
    public function __construct(
        public string $id,
        public ?string $interviewId,
        public InterviewAccessEventType $eventType,
        public \DateTimeImmutable $occurredAt,
        public ?string $actorIdentifier,
        public ?string $actorRole,
        public array $metadata,
    ) {
    }
}
