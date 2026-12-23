<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Application\Bus\EventBusInterface;
use App\Shared\Domain\Aggregate\AggregateRoot;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Contracts\Service\ResetInterface;

#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class DomainEventDispatcherListener implements ResetInterface
{
    /** @var array<int, AggregateRoot> */
    private array $aggregateRoots = [];

    public function __construct(
        private readonly EventBusInterface $eventBus,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            $this->collect($entity);
        }

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            $this->collect($entity);
        }

        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            $this->collect($entity);
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ([] === $this->aggregateRoots) {
            return;
        }

        $aggregates = $this->aggregateRoots;
        $this->aggregateRoots = [];

        foreach ($aggregates as $aggregate) {
            foreach ($aggregate->pullDomainEvents() as $event) {
                $this->eventBus->dispatch($event);
            }
        }
    }

    public function reset(): void
    {
        $this->aggregateRoots = [];
    }

    private function collect(object $entity): void
    {
        if ($entity instanceof AggregateRoot) {
            $this->aggregateRoots[spl_object_id($entity)] = $entity;
        }
    }
}
