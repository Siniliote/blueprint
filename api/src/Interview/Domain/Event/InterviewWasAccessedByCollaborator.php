<?php

declare(strict_types=1);

namespace App\Interview\Domain\Event;

use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
final readonly class InterviewWasAccessedByCollaborator extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        InterviewId $aggregateId,
        \DateTimeImmutable $occurredOn,
        public string $collaboratorId,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'interview.accessed_by_collaborator';
    }
}
