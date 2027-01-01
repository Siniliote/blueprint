<?php

declare(strict_types=1);

namespace App\User\Domain\Event;

use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;
use App\User\Domain\ValueObject\UserId;

final readonly class UserWasDeleted extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        UserId $aggregateId,
        \DateTimeImmutable $occurredOn,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'user.deleted';
    }
}
