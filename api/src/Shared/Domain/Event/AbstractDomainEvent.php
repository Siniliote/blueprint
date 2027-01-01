<?php

declare(strict_types=1);

namespace App\Shared\Domain\Event;

use App\Shared\Domain\ValueObject\AggregateRootId;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
abstract readonly class AbstractDomainEvent implements DomainEvent
{
    public function __construct(
        public EventId $eventId,
        public AggregateRootId $aggregateId,
        public \DateTimeImmutable $occurredOn,
    ) {
    }

    public function eventId(): EventId
    {
        return $this->eventId;
    }

    public function aggregateId(): AggregateRootId
    {
        return $this->aggregateId;
    }

    public function occurredOn(): \DateTimeImmutable
    {
        return $this->occurredOn;
    }
}
