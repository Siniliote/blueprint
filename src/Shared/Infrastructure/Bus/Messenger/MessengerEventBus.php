<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Messenger;

use App\Shared\Application\Bus\EventBusInterface;
use App\Shared\Domain\Event\DomainEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerEventBus implements EventBusInterface
{
    public function __construct(
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $bus,
    ) {
    }

    public function dispatch(DomainEvent $event): void
    {
        try {
            $this->bus->dispatch($event);
        } catch (HandlerFailedException $e) {
            $wrapped = $e->getWrappedExceptions();

            if (1 === \count($wrapped)) {
                $first = reset($wrapped);

                throw $first instanceof HandlerFailedException ? $e : $first;
            }

            // Preserve the full aggregated exception when multiple listeners failed
            throw $e;
        }
    }
}
