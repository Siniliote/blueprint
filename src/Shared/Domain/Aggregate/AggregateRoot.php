<?php

declare(strict_types=1);

namespace App\Shared\Domain\Aggregate;

use App\Shared\Domain\Event\DomainEvent;

abstract class AggregateRoot
{
    /** @var list<DomainEvent> */
    private array $domainEvents = [];

    protected function raise(DomainEvent $event): void
    {
        $this->domainEvents[] = $event;
    }

    public function hasRecordedDomainEvents(): bool
    {
        return [] !== $this->domainEvents;
    }

    /**
     * @return list<DomainEvent>
     */
    public function pullDomainEvents(): array
    {
        $events = $this->domainEvents;
        $this->domainEvents = [];

        return $events;
    }

    /** @api */
    public function eraseRecordedDomainEvents(): void
    {
        $this->domainEvents = [];
    }
}
