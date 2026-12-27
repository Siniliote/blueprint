<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\Entity;

use App\User\Domain\Entity\User;
use App\User\Domain\Event\UserProfileWasUpdated;
use App\User\Domain\Event\UserWasDeleted;
use App\User\Domain\Event\UserWasRegistered;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testRegisterUpdateAndDeleteRaiseDomainEvents(): void
    {
        $id = UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a');
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $updatedAt = new \DateTimeImmutable('2026-01-02T12:00:00+00:00');

        $user = User::register(
            id: $id,
            email: Email::fromString('alice@example.com'),
            firstName: ' Alice ',
            lastName: ' Martin ',
            now: $createdAt,
        );

        self::assertTrue($id->equals($user->id()));
        self::assertSame('alice@example.com', $user->email()->toString());
        self::assertSame('Alice', $user->firstName());
        self::assertSame('Martin', $user->lastName());
        self::assertSame($createdAt, $user->createdAt());
        self::assertSame($createdAt, $user->updatedAt());

        $events = $user->pullDomainEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(UserWasRegistered::class, $events[0]);
        self::assertSame('user.registered', UserWasRegistered::eventName());
        self::assertSame([], $user->pullDomainEvents());

        $user->updateProfile(
            email: Email::fromString('alice.new@example.com'),
            firstName: 'Alicia',
            lastName: 'Dupont',
            now: $updatedAt,
        );

        self::assertSame('alice.new@example.com', $user->email()->toString());
        self::assertSame('Alicia', $user->firstName());
        self::assertSame('Dupont', $user->lastName());
        self::assertSame($createdAt, $user->createdAt());
        self::assertSame($updatedAt, $user->updatedAt());

        $updateEvents = $user->pullDomainEvents();
        self::assertCount(1, $updateEvents);
        self::assertInstanceOf(UserProfileWasUpdated::class, $updateEvents[0]);
        self::assertSame('user.profile_updated', UserProfileWasUpdated::eventName());

        $user->markAsDeleted($updatedAt);
        $deleteEvents = $user->pullDomainEvents();
        self::assertCount(1, $deleteEvents);
        self::assertInstanceOf(UserWasDeleted::class, $deleteEvents[0]);
        self::assertSame('user.deleted', UserWasDeleted::eventName());
    }

    public function testUpdateProfileIsIdempotentWhenNothingChanges(): void
    {
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $later = new \DateTimeImmutable('2026-01-02T12:00:00+00:00');

        $user = User::register(
            id: UserId::generate(),
            email: Email::fromString('alice@example.com'),
            firstName: 'Alice',
            lastName: 'Martin',
            now: $createdAt,
        );
        self::assertTrue($user->hasRecordedDomainEvents());
        $user->pullDomainEvents();
        self::assertFalse($user->hasRecordedDomainEvents());

        $user->updateProfile(
            email: Email::fromString('ALICE@example.com'),
            firstName: '  Alice  ',
            lastName: ' Martin ',
            now: $later,
        );

        self::assertSame($createdAt, $user->updatedAt());
        self::assertFalse($user->hasRecordedDomainEvents());
        self::assertSame([], $user->pullDomainEvents());
    }
}
