<?php

declare(strict_types=1);

namespace App\User\Domain\Event;

use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;
use App\User\Domain\ValueObject\UserId;

/** @api */
final readonly class UserProfileWasUpdated extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        UserId $aggregateId,
        \DateTimeImmutable $occurredOn,
        public string $email,
        public string $firstName,
        public string $lastName,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'user.profile_updated';
    }
}
