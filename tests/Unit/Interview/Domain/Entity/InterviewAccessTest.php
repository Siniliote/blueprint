<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\Entity;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Entity\InterviewAccessEvent;
use App\Interview\Domain\Event\InterviewAccessPasswordWasReset;
use App\Interview\Domain\Event\InterviewAccessWasGenerated;
use App\Interview\Domain\Event\InterviewAccessWasRegenerated;
use App\Interview\Domain\Event\InterviewAccessWasRevoked;
use App\Interview\Domain\Exception\InterviewAccessNotActiveException;
use App\Interview\Domain\Exception\InvalidAccessExpirationException;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use PHPUnit\Framework\TestCase;

final class InterviewAccessTest extends TestCase
{
    public function testGenerateEffectiveStatusBoundaryResetRevokeRegenerateAndRecordAccess(): void
    {
        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $expiresAt = new \DateTimeImmutable('2026-03-10T10:00:00+00:00');
        $interview = $this->createInterview($t0);
        $accessId = InterviewAccessId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4e01');
        $tokenHash1 = AccessTokenHash::fromString(hash('sha256', 'token-1'));

        // 1. Generate
        $access = InterviewAccess::generate(
            id: $accessId,
            interview: $interview,
            tokenHash: $tokenHash1,
            passwordHash: 'hash-1',
            expiresAt: $expiresAt,
            now: $t0,
        );

        self::assertTrue($accessId->equals($access->id()));
        self::assertSame($interview, $access->interview());
        self::assertTrue($interview->id()->equals($access->interviewId()));
        self::assertTrue($tokenHash1->equals($access->tokenHash()));
        self::assertSame('hash-1', $access->passwordHash());
        self::assertSame(1, $access->credentialVersion());
        self::assertSame(InterviewAccessStatus::ACTIVE, $access->status());
        self::assertSame($expiresAt, $access->expiresAt());
        self::assertNull($access->revokedAt());
        self::assertNull($access->lastAccessedAt());
        self::assertSame($t0, $access->createdAt());
        self::assertSame($t0, $access->updatedAt());

        // Effective status boundaries: strictly before -> ACTIVE, exact boundary (==) -> EXPIRED, after -> EXPIRED
        self::assertSame(InterviewAccessStatus::ACTIVE, $access->effectiveStatus(new \DateTimeImmutable('2026-03-10T09:59:59+00:00')));
        self::assertSame(InterviewAccessStatus::EXPIRED, $access->effectiveStatus($expiresAt));
        self::assertSame(InterviewAccessStatus::EXPIRED, $access->effectiveStatus(new \DateTimeImmutable('2026-03-10T10:00:01+00:00')));

        $genEvents = $access->pullDomainEvents();
        self::assertCount(1, $genEvents);
        self::assertInstanceOf(InterviewAccessWasGenerated::class, $genEvents[0]);
        self::assertSame('interview.access_generated', InterviewAccessWasGenerated::eventName());
        self::assertSame($interview->id()->toString(), $genEvents[0]->interviewId);
        self::assertSame($expiresAt, $genEvents[0]->expiresAt);

        // 2. Reset password while ACTIVE -> increments credentialVersion, updates passwordHash & updatedAt
        $t1 = new \DateTimeImmutable('2026-03-02T10:00:00+00:00');
        $access->resetPassword('hash-2', $t1);

        self::assertSame('hash-2', $access->passwordHash());
        self::assertSame(2, $access->credentialVersion());
        self::assertSame($t1, $access->updatedAt());

        $resetEvents = $access->pullDomainEvents();
        self::assertCount(1, $resetEvents);
        self::assertInstanceOf(InterviewAccessPasswordWasReset::class, $resetEvents[0]);
        self::assertSame('interview.access_password_reset', InterviewAccessPasswordWasReset::eventName());
        self::assertSame(2, $resetEvents[0]->credentialVersion);

        // Reset password when EXPIRED fails
        try {
            $access->resetPassword('hash-expired', $expiresAt);
            self::fail('Expected InterviewAccessNotActiveException on expired resetPassword.');
        } catch (InterviewAccessNotActiveException $e) {
            self::assertStringContainsString('EXPIRED', $e->getMessage());
        }

        // Revoke when EXPIRED fails
        try {
            $access->revoke($expiresAt);
            self::fail('Expected InterviewAccessNotActiveException on expired revoke.');
        } catch (InterviewAccessNotActiveException $e) {
            self::assertStringContainsString('EXPIRED', $e->getMessage());
        }

        // 3. Record successful access
        $t2 = new \DateTimeImmutable('2026-03-03T10:00:00+00:00');
        $access->recordSuccessfulAccess($t2);
        self::assertSame($t2, $access->lastAccessedAt());
        self::assertSame($t2, $access->updatedAt());

        // 4. Revoke while ACTIVE
        $t3 = new \DateTimeImmutable('2026-03-04T10:00:00+00:00');
        $access->revoke($t3);
        self::assertSame(InterviewAccessStatus::REVOKED, $access->status());
        self::assertSame(InterviewAccessStatus::REVOKED, $access->effectiveStatus($t3));
        self::assertSame(InterviewAccessStatus::REVOKED, $access->effectiveStatus(new \DateTimeImmutable('2026-03-20T10:00:00+00:00')));
        self::assertSame($t3, $access->revokedAt());
        self::assertSame(3, $access->credentialVersion());

        $revokeEvents = $access->pullDomainEvents();
        self::assertCount(1, $revokeEvents);
        self::assertInstanceOf(InterviewAccessWasRevoked::class, $revokeEvents[0]);
        self::assertSame('interview.access_revoked', InterviewAccessWasRevoked::eventName());
        self::assertSame(3, $revokeEvents[0]->credentialVersion);

        // Reset password and revoke on REVOKED fail
        try {
            $access->resetPassword('hash-revoked', $t3);
            self::fail('Expected InterviewAccessNotActiveException on revoked resetPassword.');
        } catch (InterviewAccessNotActiveException $e) {
            self::assertStringContainsString('REVOKED', $e->getMessage());
        }

        try {
            $access->revoke($t3);
            self::fail('Expected InterviewAccessNotActiveException on second revoke.');
        } catch (InterviewAccessNotActiveException $e) {
            self::assertStringContainsString('REVOKED', $e->getMessage());
        }

        // 5. Regenerate from REVOKED without new password -> reactivates, clears revokedAt, keeps hash-2
        $t4 = new \DateTimeImmutable('2026-03-05T10:00:00+00:00');
        $tokenHash2 = AccessTokenHash::fromString(hash('sha256', 'token-2'));
        $newExpires = new \DateTimeImmutable('2026-03-06T10:00:00+00:00');
        $access->regenerate($tokenHash2, null, $newExpires, $t4);

        self::assertTrue($tokenHash2->equals($access->tokenHash()));
        self::assertSame('hash-2', $access->passwordHash());
        self::assertSame(4, $access->credentialVersion());
        self::assertSame(InterviewAccessStatus::ACTIVE, $access->status());
        self::assertNull($access->revokedAt());
        self::assertSame($newExpires, $access->expiresAt());
        self::assertSame($t4, $access->updatedAt());

        $regenEvents1 = $access->pullDomainEvents();
        self::assertCount(1, $regenEvents1);
        self::assertInstanceOf(InterviewAccessWasRegenerated::class, $regenEvents1[0]);
        self::assertSame('interview.access_regenerated', InterviewAccessWasRegenerated::eventName());
        self::assertFalse($regenEvents1[0]->passwordChanged);
        self::assertSame(4, $regenEvents1[0]->credentialVersion);

        // 6. Regenerate from EXPIRED with new password and null expiration -> reactivates without expiry
        $t5 = new \DateTimeImmutable('2026-03-08T10:00:00+00:00');
        self::assertSame(InterviewAccessStatus::EXPIRED, $access->effectiveStatus($t5));
        $tokenHash3 = AccessTokenHash::fromString(hash('sha256', 'token-3'));
        $access->regenerate($tokenHash3, 'hash-3', null, $t5);

        self::assertTrue($tokenHash3->equals($access->tokenHash()));
        self::assertSame('hash-3', $access->passwordHash());
        self::assertSame(5, $access->credentialVersion());
        self::assertSame(InterviewAccessStatus::ACTIVE, $access->effectiveStatus($t5));
        self::assertNull($access->expiresAt());

        $regenEvents2 = $access->pullDomainEvents();
        self::assertCount(1, $regenEvents2);
        self::assertInstanceOf(InterviewAccessWasRegenerated::class, $regenEvents2[0]);
        self::assertTrue($regenEvents2[0]->passwordChanged);

        // 7. Regenerate from ACTIVE also succeeds
        $t6 = new \DateTimeImmutable('2026-03-09T10:00:00+00:00');
        $tokenHash4 = AccessTokenHash::fromString(hash('sha256', 'token-4'));
        $access->regenerate($tokenHash4, null, null, $t6);
        self::assertTrue($tokenHash4->equals($access->tokenHash()));
        self::assertSame(6, $access->credentialVersion());
    }

    public function testGenerateAndRegenerateRejectNonFutureExpiration(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $interview = $this->createInterview($now);
        $tokenHash = AccessTokenHash::fromString(hash('sha256', 'token-1'));

        // Exact boundary expiresAt == now
        try {
            InterviewAccess::generate(InterviewAccessId::generate(), $interview, $tokenHash, 'hash-1', $now, $now);
            self::fail('Expected InvalidAccessExpirationException when expiresAt equals now.');
        } catch (InvalidAccessExpirationException) {
            // Expected
        }

        // Past expiresAt < now
        try {
            InterviewAccess::generate(
                InterviewAccessId::generate(),
                $interview,
                $tokenHash,
                'hash-1',
                new \DateTimeImmutable('2026-03-01T09:59:59+00:00'),
                $now,
            );
            self::fail('Expected InvalidAccessExpirationException when expiresAt is in the past.');
        } catch (InvalidAccessExpirationException) {
            // Expected
        }

        $access = InterviewAccess::generate(InterviewAccessId::generate(), $interview, $tokenHash, 'hash-1', null, $now);

        $this->expectException(InvalidAccessExpirationException::class);
        $access->regenerate(AccessTokenHash::fromString(hash('sha256', 'token-2')), null, $now, $now);
    }

    public function testInterviewAccessEventRecordExposesAllFields(): void
    {
        $id = InterviewAccessEventId::generate();
        $interviewId = InterviewId::generate();
        $occurredAt = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $event = InterviewAccessEvent::record(
            id: $id,
            interviewId: $interviewId,
            eventType: InterviewAccessEventType::ACCESS_GENERATED,
            occurredAt: $occurredAt,
            actorIdentifier: 'lead@example.com',
            actorRole: 'LEAD',
            metadata: ['expiresAt' => null],
        );

        self::assertTrue($id->equals($event->id()));
        self::assertNotNull($event->interviewId());
        self::assertTrue($interviewId->equals($event->interviewId()));
        self::assertSame(InterviewAccessEventType::ACCESS_GENERATED, $event->eventType());
        self::assertSame($occurredAt, $event->occurredAt());
        self::assertSame('lead@example.com', $event->actorIdentifier());
        self::assertSame('LEAD', $event->actorRole());
        self::assertSame(['expiresAt' => null], $event->metadata());
    }

    private function createInterview(\DateTimeImmutable $now): Interview
    {
        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Back'),
            CollaboratorProfile::BACK,
            $now,
        );
        $idGenerator = new class implements InterviewIdGenerator {
            public function nextCollaboratorId(): CollaboratorId
            {
                return CollaboratorId::generate();
            }

            public function nextInterviewId(): InterviewId
            {
                return InterviewId::generate();
            }

            public function nextQuestionEntryId(): InterviewQuestionEntryId
            {
                return InterviewQuestionEntryId::generate();
            }

            public function nextAccessId(): InterviewAccessId
            {
                return InterviewAccessId::generate();
            }

            public function nextAccessEventId(): InterviewAccessEventId
            {
                return InterviewAccessEventId::generate();
            }

            public function nextAccessSessionId(): InterviewAccessSessionId
            {
                return InterviewAccessSessionId::generate();
            }
        };

        return Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
    }
}
