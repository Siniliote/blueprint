<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\Entity;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Event\CollaboratorWasCreated;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use PHPUnit\Framework\TestCase;

final class CollaboratorTest extends TestCase
{
    public function testCreateInitializesCollaboratorAndRaisesDomainEvent(): void
    {
        $id = CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01');
        $name = CollaboratorName::fromString('  Alice   Martin  ');
        $now = new \DateTimeImmutable('2026-03-01T09:00:00+00:00');

        $collaborator = Collaborator::create(
            id: $id,
            displayName: $name,
            profile: CollaboratorProfile::BACK,
            now: $now,
        );

        self::assertTrue($id->equals($collaborator->id()));
        self::assertSame('Alice   Martin', $collaborator->displayName()->toString());
        self::assertSame('alice martin', $collaborator->normalizedName());
        self::assertSame(CollaboratorProfile::BACK, $collaborator->profile());
        self::assertTrue($collaborator->isActive());
        self::assertSame($now, $collaborator->createdAt());
        self::assertSame($now, $collaborator->updatedAt());

        $events = $collaborator->pullDomainEvents();
        self::assertCount(1, $events);
        self::assertInstanceOf(CollaboratorWasCreated::class, $events[0]);
        self::assertSame('interview.collaborator_created', CollaboratorWasCreated::eventName());
        self::assertTrue($id->equals($events[0]->aggregateId()));
        self::assertSame($now, $events[0]->occurredOn());
        self::assertSame('Alice   Martin', $events[0]->displayName);
        self::assertSame('BACK', $events[0]->profile);
        self::assertSame([], $collaborator->pullDomainEvents());
    }
}
