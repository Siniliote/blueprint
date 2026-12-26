<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Doctrine;

use App\Shared\Application\Bus\EventBusInterface;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Infrastructure\Doctrine\DomainEventDispatcherListener;
use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserProfileWasUpdated;
use App\User\Domain\Event\UserWasDeleted;
use App\User\Domain\Event\UserWasRegistered;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;

final class DomainEventDispatcherListenerTest extends TestCase
{
    public function testItCollectsInsertionsUpdatesAndDeletionsAndResetsState(): void
    {
        $eventBus = new class implements EventBusInterface {
            /** @var list<DomainEvent> */
            private array $dispatched = [];

            public function dispatch(DomainEvent $event): void
            {
                $this->dispatched[] = $event;
            }

            /**
             * @return list<DomainEvent>
             */
            public function pullDispatched(): array
            {
                $events = $this->dispatched;
                $this->dispatched = [];

                return $events;
            }
        };

        $now = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $inserted = User::register(UserId::generate(), Email::fromString('a@example.com'), 'A', 'One', $now);
        $updated = User::register(UserId::generate(), Email::fromString('b@example.com'), 'B', 'Two', $now);
        $updated->pullDomainEvents();
        $updated->updateProfile(Email::fromString('b2@example.com'), 'B2', 'Two', $now);

        $deleted = User::register(UserId::generate(), Email::fromString('c@example.com'), 'C', 'Three', $now);
        $deleted->pullDomainEvents();
        $deleted->markAsDeleted($now);

        $uow = self::createStub(UnitOfWork::class);
        $uow->method('getScheduledEntityInsertions')->willReturn([$inserted, $inserted]); // duplicate check
        $uow->method('getScheduledEntityUpdates')->willReturn([$updated]);
        $uow->method('getScheduledEntityDeletions')->willReturn([$deleted]);

        $em = self::createStub(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);

        $listener = new DomainEventDispatcherListener($eventBus);
        $listener->onFlush(new OnFlushEventArgs($em));
        $listener->postFlush(new PostFlushEventArgs($em));

        $dispatched = $eventBus->pullDispatched();
        self::assertCount(3, $dispatched);
        self::assertInstanceOf(UserWasRegistered::class, $dispatched[0]);
        self::assertInstanceOf(UserProfileWasUpdated::class, $dispatched[1]);
        self::assertInstanceOf(UserWasDeleted::class, $dispatched[2]);

        // Second postFlush dispatches nothing because queue was purged
        $listener->postFlush(new PostFlushEventArgs($em));
        self::assertSame([], $eventBus->pullDispatched());

        // Reset clears collected aggregates before postFlush (FrankenPHP worker safety)
        $orphan = User::register(UserId::generate(), Email::fromString('d@example.com'), 'D', 'Four', $now);
        $uow2 = self::createStub(UnitOfWork::class);
        $uow2->method('getScheduledEntityInsertions')->willReturn([$orphan]);
        $uow2->method('getScheduledEntityUpdates')->willReturn([]);
        $uow2->method('getScheduledEntityDeletions')->willReturn([]);
        $em2 = self::createStub(EntityManagerInterface::class);
        $em2->method('getUnitOfWork')->willReturn($uow2);

        $listener->onFlush(new OnFlushEventArgs($em2));
        $listener->reset();
        $listener->postFlush(new PostFlushEventArgs($em2));

        self::assertSame([], $eventBus->pullDispatched());
    }
}
