<?php

declare(strict_types=1);

namespace App\Interview\Domain\Event;

use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
final readonly class InterviewWasOpened extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        InterviewId $aggregateId,
        \DateTimeImmutable $occurredOn,
        public string $collaboratorId,
        public string $collaboratorProfile,
        public string $period,
        public int $questionCount,
        public \DateTimeImmutable $templateCapturedAt,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'interview.interview_opened';
    }
}
