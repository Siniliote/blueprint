<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\Entity;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Exception\InvalidInterviewAccessSessionIdException;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorFeedbackStatus;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use PHPUnit\Framework\TestCase;

final class InterviewAccessSessionTest extends TestCase
{
    public function testIssueIsActiveSlidingAndAbsoluteTtlTouchAndRevoke(): void
    {
        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        [$interview, $access] = $this->createInterviewAndAccess($t0);

        $sessionId = InterviewAccessSessionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f01');
        $sessionTokenHash = AccessTokenHash::fromString(hash('sha256', 'session-token-1'));

        $session = InterviewAccessSession::issue(
            id: $sessionId,
            access: $access,
            interviewId: $interview->id(),
            collaboratorId: $interview->collaboratorId(),
            tokenHash: $sessionTokenHash,
            now: $t0,
        );

        self::assertTrue($sessionId->equals($session->id()));
        self::assertSame($access, $session->interviewAccess());
        self::assertTrue($interview->id()->equals($session->interviewId()));
        self::assertTrue($interview->collaboratorId()->equals($session->collaboratorId()));
        self::assertTrue($sessionTokenHash->equals($session->tokenHash()));
        self::assertSame(1, $session->credentialVersion());
        self::assertSame($t0, $session->createdAt());
        self::assertSame('2026-03-01T10:30:00+00:00', $session->expiresAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-03-01T12:00:00+00:00', $session->absoluteExpiresAt()->format(\DateTimeInterface::ATOM));
        self::assertNull($session->lastSeenAt());
        self::assertNull($session->revokedAt());
        self::assertNull($session->revocationReason());

        // Active strictly before sliding expiry, inactive at exact sliding boundary (10:30:00)
        self::assertTrue($session->isActive(new \DateTimeImmutable('2026-03-01T10:29:59+00:00'), 1));
        self::assertFalse($session->isActive(new \DateTimeImmutable('2026-03-01T10:30:00+00:00'), 1));
        self::assertFalse($session->isActive(new \DateTimeImmutable('2026-03-01T10:30:01+00:00'), 1));

        // Credential version mismatch -> inactive immediately
        self::assertFalse($session->isActive(new \DateTimeImmutable('2026-03-01T10:05:00+00:00'), 2));

        // Touch at T+20 min extends sliding TTL to T+50 min (10:50:00)
        $t20 = new \DateTimeImmutable('2026-03-01T10:20:00+00:00');
        $session->touch($t20);
        self::assertSame($t20, $session->lastSeenAt());
        self::assertSame('2026-03-01T10:50:00+00:00', $session->expiresAt()->format(\DateTimeInterface::ATOM));
        self::assertTrue($session->isActive(new \DateTimeImmutable('2026-03-01T10:49:59+00:00'), 1));

        // Touch at T+1h45m (11:45:00) caps sliding TTL at absoluteExpiresAt (12:00:00, NOT 12:15:00)
        $t105 = new \DateTimeImmutable('2026-03-01T11:45:00+00:00');
        $session->touch($t105);
        self::assertSame($t105, $session->lastSeenAt());
        self::assertSame('2026-03-01T12:00:00+00:00', $session->expiresAt()->format(\DateTimeInterface::ATOM));

        // Active 1s before absolute expiry, inactive at exact absolute boundary (12:00:00)
        self::assertTrue($session->isActive(new \DateTimeImmutable('2026-03-01T11:59:59+00:00'), 1));
        self::assertFalse($session->isActive(new \DateTimeImmutable('2026-03-01T12:00:00+00:00'), 1));

        // Revoke marks session inactive and is idempotent on subsequent calls
        $tRevoked = new \DateTimeImmutable('2026-03-01T11:50:00+00:00');
        $session->revoke($tRevoked, 'logout');
        self::assertSame($tRevoked, $session->revokedAt());
        self::assertSame('logout', $session->revocationReason());
        self::assertFalse($session->isActive(new \DateTimeImmutable('2026-03-01T11:51:00+00:00'), 1));

        $session->revoke(new \DateTimeImmutable('2026-03-01T11:55:00+00:00'), 'access_revoked');
        self::assertSame($tRevoked, $session->revokedAt());
        self::assertSame('logout', $session->revocationReason());
    }

    public function testSessionIdAndCollaboratorFeedbackStatusValueObjects(): void
    {
        self::assertSame(['NONE', 'IN_PROGRESS', 'SHARED'], CollaboratorFeedbackStatus::values());

        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f99';
        $id = InterviewAccessSessionId::fromString($uuid);
        self::assertSame($uuid, $id->toString());
        self::assertTrue($id->equals(InterviewAccessSessionId::fromString(strtoupper($uuid))));

        $failure = InterviewAccessSessionId::create('invalid-session-id');
        self::assertTrue($failure->isFailure());
        self::assertInstanceOf(InvalidInterviewAccessSessionIdException::class, $failure->error());
        self::assertSame('Invalid interview access session ID "invalid-session-id".', $failure->error()->getMessage());
    }

    public function testIssueClampsSlidingAndAbsoluteTtlToParentAccessExpiration(): void
    {
        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        // 1. Access expires in 10 min (< 30 min sliding and < 2h absolute) -> both clamped to 10:10
        $expiresIn10m = new \DateTimeImmutable('2026-03-01T10:10:00+00:00');
        [$interview1, $access1] = $this->createInterviewAndAccess($t0, $expiresIn10m);
        $session1 = InterviewAccessSession::issue(
            InterviewAccessSessionId::generate(),
            $access1,
            $interview1->id(),
            $interview1->collaboratorId(),
            AccessTokenHash::fromString(hash('sha256', 'tok-10m')),
            $t0,
        );
        self::assertSame('2026-03-01T10:10:00+00:00', $session1->expiresAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-03-01T10:10:00+00:00', $session1->absoluteExpiresAt()->format(\DateTimeInterface::ATOM));

        // 2. Access expires in 1 hour (> 30 min sliding, < 2h absolute) -> sliding=10:30, absolute clamped to 11:00
        $expiresIn1h = new \DateTimeImmutable('2026-03-01T11:00:00+00:00');
        [$interview2, $access2] = $this->createInterviewAndAccess($t0, $expiresIn1h);
        $session2 = InterviewAccessSession::issue(
            InterviewAccessSessionId::generate(),
            $access2,
            $interview2->id(),
            $interview2->collaboratorId(),
            AccessTokenHash::fromString(hash('sha256', 'tok-1h')),
            $t0,
        );
        self::assertSame('2026-03-01T10:30:00+00:00', $session2->expiresAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-03-01T11:00:00+00:00', $session2->absoluteExpiresAt()->format(\DateTimeInterface::ATOM));

        // 3. Access expires in 5 hours (> 2h absolute) -> sliding=10:30, absolute stays 12:00
        $expiresIn5h = new \DateTimeImmutable('2026-03-01T15:00:00+00:00');
        [$interview3, $access3] = $this->createInterviewAndAccess($t0, $expiresIn5h);
        $session3 = InterviewAccessSession::issue(
            InterviewAccessSessionId::generate(),
            $access3,
            $interview3->id(),
            $interview3->collaboratorId(),
            AccessTokenHash::fromString(hash('sha256', 'tok-5h')),
            $t0,
        );
        self::assertSame('2026-03-01T10:30:00+00:00', $session3->expiresAt()->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-03-01T12:00:00+00:00', $session3->absoluteExpiresAt()->format(\DateTimeInterface::ATOM));
    }

    /**
     * @return array{Interview, InterviewAccess}
     */
    private function createInterviewAndAccess(\DateTimeImmutable $now, ?\DateTimeImmutable $expiresAt = null): array
    {
        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Session'),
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

        $interview = Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );

        $access = InterviewAccess::generate(
            InterviewAccessId::generate(),
            $interview,
            AccessTokenHash::fromString(hash('sha256', 'access-token')),
            'password-hash',
            $expiresAt,
            $now,
        );

        return [$interview, $access];
    }
}
