<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Event;

use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
final readonly class QuestionStatusWasChanged extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        QuestionId $aggregateId,
        \DateTimeImmutable $occurredOn,
        public string $previousStatus,
        public string $newStatus,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'question_catalog.question_status_changed';
    }
}
