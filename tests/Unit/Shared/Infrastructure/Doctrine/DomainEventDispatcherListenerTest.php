<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Doctrine;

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
use Doctrine\ORM\Event\OnClearEventArgs;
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
        $uow->method('getIdentityMap')->willReturn([]);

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
        $uow2->method('getIdentityMap')->willReturn([]);
        $em2 = self::createStub(EntityManagerInterface::class);
        $em2->method('getUnitOfWork')->willReturn($uow2);

        $listener->onFlush(new OnFlushEventArgs($em2));
        $listener->reset();
        $listener->postFlush(new PostFlushEventArgs($em2));

        self::assertSame([], $eventBus->pullDispatched());
    }

    public function testOnFlushClearsStaleAggregatesOnClearResetsAndIdentityMapEventsAreDispatched(): void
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
        $listener = new DomainEventDispatcherListener($eventBus);

        // 1. Aborted flush: onFlush without postFlush must not leak into the next flush
        $aborted = User::register(UserId::generate(), Email::fromString('aborted@example.com'), 'Aborted', 'User', $now);
        $uowAborted = self::createStub(UnitOfWork::class);
        $uowAborted->method('getScheduledEntityInsertions')->willReturn([$aborted]);
        $uowAborted->method('getScheduledEntityUpdates')->willReturn([]);
        $uowAborted->method('getScheduledEntityDeletions')->willReturn([]);
        $uowAborted->method('getIdentityMap')->willReturn([]);
        $emAborted = self::createStub(EntityManagerInterface::class);
        $emAborted->method('getUnitOfWork')->willReturn($uowAborted);

        $listener->onFlush(new OnFlushEventArgs($emAborted));

        // 2. Next flush with an aggregate only in IdentityMap (no column change, but has recorded events)
        $identityMapWithEvent = User::register(UserId::generate(), Email::fromString('im@example.com'), 'Im', 'User', $now);
        $identityMapWithoutEvent = User::register(UserId::generate(), Email::fromString('clean@example.com'), 'Clean', 'User', $now);
        $identityMapWithoutEvent->pullDomainEvents();

        $uowNext = self::createStub(UnitOfWork::class);
        $uowNext->method('getScheduledEntityInsertions')->willReturn([]);
        $uowNext->method('getScheduledEntityUpdates')->willReturn([]);
        $uowNext->method('getScheduledEntityDeletions')->willReturn([]);
        $uowNext->method('getIdentityMap')->willReturn([
            User::class => [
                '1' => $identityMapWithEvent,
                '2' => $identityMapWithoutEvent,
            ],
        ]);
        $emNext = self::createStub(EntityManagerInterface::class);
        $emNext->method('getUnitOfWork')->willReturn($uowNext);

        $listener->onFlush(new OnFlushEventArgs($emNext));
        $listener->postFlush(new PostFlushEventArgs($emNext));

        $dispatched = $eventBus->pullDispatched();
        self::assertCount(1, $dispatched);
        self::assertInstanceOf(UserWasRegistered::class, $dispatched[0]);
        self::assertSame('im@example.com', $dispatched[0]->email);

        // 3. onClear clears buffered aggregates before postFlush
        $cleared = User::register(UserId::generate(), Email::fromString('cleared@example.com'), 'Cleared', 'User', $now);
        $uowClear = self::createStub(UnitOfWork::class);
        $uowClear->method('getScheduledEntityInsertions')->willReturn([$cleared]);
        $uowClear->method('getScheduledEntityUpdates')->willReturn([]);
        $uowClear->method('getScheduledEntityDeletions')->willReturn([]);
        $uowClear->method('getIdentityMap')->willReturn([]);
        $emClear = self::createStub(EntityManagerInterface::class);
        $emClear->method('getUnitOfWork')->willReturn($uowClear);

        $listener->onFlush(new OnFlushEventArgs($emClear));
        $listener->onClear(new OnClearEventArgs($emClear));
        $listener->postFlush(new PostFlushEventArgs($emClear));

        self::assertSame([], $eventBus->pullDispatched());
    }
}
