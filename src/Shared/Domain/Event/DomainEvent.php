<?php

declare(strict_types=1);

namespace App\Shared\Domain\Event;

use App\Shared\Domain\ValueObject\AggregateRootId;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
interface DomainEvent
{
    public static function eventName(): string;

    public function eventId(): EventId;

    public function aggregateId(): AggregateRootId;

    public function occurredOn(): \DateTimeImmutable;
}
