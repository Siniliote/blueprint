<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Messenger;

use App\Shared\Application\Bus\Command;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Event\AbstractDomainEvent;
use App\Shared\Domain\ValueObject\EventId;
use App\Shared\Infrastructure\Bus\Messenger\MessengerCommandBus;
use App\Shared\Infrastructure\Bus\Messenger\MessengerEventBus;
use App\Shared\Infrastructure\Bus\Messenger\MessengerQueryBus;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

final class MessengerBusesTest extends TestCase
{
    public function testCommandBusUnwrapsNestedHandlerFailedException(): void
    {
        $command = new class implements Command {};
        $domainException = new \DomainException('Domain failure');

        $innerBus = self::createStub(MessageBusInterface::class);
        $innerBus->method('dispatch')->willThrowException(
            new HandlerFailedException(
                new Envelope($command),
                [new HandlerFailedException(new Envelope($command), [$domainException])],
            ),
        );

        $commandBus = new MessengerCommandBus($innerBus);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Domain failure');
        $commandBus->dispatch($command);
    }

    public function testQueryBusReturnsHandledResultAndUnwrapsException(): void
    {
        /** @var Query<string> $query */
        $query = new class implements Query {};

        $innerBus = self::createStub(MessageBusInterface::class);
        $innerBus->method('dispatch')->willReturn(
            new Envelope($query, [new HandledStamp('result-value', 'handler')]),
        );

        $queryBus = new MessengerQueryBus($innerBus);
        self::assertSame('result-value', $queryBus->ask($query));

        $failingBus = self::createStub(MessageBusInterface::class);
        $failingBus->method('dispatch')->willThrowException(
            new HandlerFailedException(new Envelope($query), [new \DomainException('Not found')]),
        );

        $this->expectException(\DomainException::class);
        (new MessengerQueryBus($failingBus))->ask($query);
    }

    public function testEventBusPreservesAggregatedExceptionWhenMultipleListenersFail(): void
    {
        $event = new readonly class(EventId::generate(), UserId::generate(), new \DateTimeImmutable()) extends AbstractDomainEvent {
            public static function eventName(): string
            {
                return 'test.event';
            }
        };

        $aggregated = new HandlerFailedException(
            new Envelope($event),
            [new \RuntimeException('First'), new \RuntimeException('Second')],
        );

        $innerBus = self::createStub(MessageBusInterface::class);
        $innerBus->method('dispatch')->willThrowException($aggregated);

        $eventBus = new MessengerEventBus($innerBus);

        $this->expectException(HandlerFailedException::class);
        $eventBus->dispatch($event);
    }
}
