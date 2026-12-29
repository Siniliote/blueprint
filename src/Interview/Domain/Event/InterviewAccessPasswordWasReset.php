<?php

declare(strict_types=1);

namespace App\Interview\Domain\Event;

use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
final readonly class InterviewAccessPasswordWasReset extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        InterviewAccessId $aggregateId,
        \DateTimeImmutable $occurredOn,
        public string $interviewId,
        public int $credentialVersion,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'interview.access_password_reset';
    }
}
