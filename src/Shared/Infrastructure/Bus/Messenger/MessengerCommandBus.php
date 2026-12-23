<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Messenger;

use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\CommandBusInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerCommandBus implements CommandBusInterface
{
    public function __construct(
        #[Autowire(service: 'command.bus')]
        private MessageBusInterface $bus,
    ) {
    }

    public function dispatch(Command $command): void
    {
        try {
            $this->bus->dispatch($command);
        } catch (HandlerFailedException $e) {
            throw $this->unwrapException($e);
        }
    }

    private function unwrapException(HandlerFailedException $e): \Throwable
    {
        $wrapped = $e->getWrappedExceptions();

        if (1 === \count($wrapped)) {
            $first = reset($wrapped);

            return $first instanceof HandlerFailedException
                ? $this->unwrapException($first)
                : $first;
        }

        return $e;
    }
}
