<?php

declare(strict_types=1);

namespace App\Interview\Domain\Event;

use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
final readonly class CollaboratorWasCreated extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        CollaboratorId $aggregateId,
        \DateTimeImmutable $occurredOn,
        public string $displayName,
        public string $profile,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'interview.collaborator_created';
    }
}
