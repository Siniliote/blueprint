<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Messenger;

use App\Shared\Application\Bus\Query;
use App\Shared\Application\Bus\QueryBusInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerQueryBus implements QueryBusInterface
{
    use HandleTrait;

    public function __construct(
        #[Autowire(service: 'query.bus')]
        MessageBusInterface $bus,
    ) {
        $this->messageBus = $bus;
    }

    /**
     * @template TResult
     *
     * @param Query<TResult> $query
     *
     * @return TResult
     */
    public function ask(Query $query): mixed
    {
        try {
            /** @var TResult $result */
            $result = $this->handle($query);

            return $result;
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
