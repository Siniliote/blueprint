<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Event;

use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;

/** @api */
final readonly class QuestionWasUpdated extends AbstractDomainEvent
{
    public function __construct(
        EventId $eventId,
        QuestionId $aggregateId,
        \DateTimeImmutable $occurredOn,
        public string $themeId,
        public string $label,
        public string $roleTarget,
        public bool $required,
        public int $displayOrder,
    ) {
        parent::__construct($eventId, $aggregateId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'question_catalog.question_updated';
    }
}
