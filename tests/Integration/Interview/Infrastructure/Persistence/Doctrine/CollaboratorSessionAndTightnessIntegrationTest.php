<?php

declare(strict_types=1);

namespace App\Tests\Integration\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Application\Query\CollaboratorInterviewFinderInterface;
use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Repository\InterviewQuestionEntryRepository;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorFeedbackStatus;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CollaboratorSessionAndTightnessIntegrationTest extends KernelTestCase
{
    public function testSessionRepositoryRoundTripAndBulkRevocationWithIdentityMapCoherence(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $sessionRepo = $container->get(InterviewAccessSessionRepository::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);

        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $t1 = new \DateTimeImmutable('2026-03-01T10:15:00+00:00');

        $alice = Collaborator::create(CollaboratorId::generate(), CollaboratorName::fromString('Alice Session'), CollaboratorProfile::BACK, $t0);
        $bob = Collaborator::create(CollaboratorId::generate(), CollaboratorName::fromString('Bob Session'), CollaboratorProfile::FRONT, $t0);

        $interviewA = Interview::open(InterviewId::generate(), $alice, InterviewPeriod::fromString('S1 2026'), $t0, [], $idGenerator, $t0);
        $interviewB = Interview::open(InterviewId::generate(), $bob, InterviewPeriod::fromString('S1 2026'), $t0, [], $idGenerator, $t0);

        $accessA = InterviewAccess::generate(InterviewAccessId::generate(), $interviewA, AccessTokenHash::fromString(hash('sha256', 'acc-a')), 'hash-a', null, $t0);
        $accessB = InterviewAccess::generate(InterviewAccessId::generate(), $interviewB, AccessTokenHash::fromString(hash('sha256', 'acc-b')), 'hash-b', null, $t0);

        $tokenHashA1 = AccessTokenHash::fromString(hash('sha256', 'sess-a1'));
        $tokenHashA2 = AccessTokenHash::fromString(hash('sha256', 'sess-a2'));
        $tokenHashB1 = AccessTokenHash::fromString(hash('sha256', 'sess-b1'));

        $sessionA1 = InterviewAccessSession::issue(InterviewAccessSessionId::generate(), $accessA, $interviewA->id(), $alice->id(), $tokenHashA1, $t0);
        $sessionA2 = InterviewAccessSession::issue(InterviewAccessSessionId::generate(), $accessA, $interviewA->id(), $alice->id(), $tokenHashA2, $t0);
        $sessionB1 = InterviewAccessSession::issue(InterviewAccessSessionId::generate(), $accessB, $interviewB->id(), $bob->id(), $tokenHashB1, $t0);

        foreach ([$alice, $bob, $interviewA, $interviewB, $accessA, $accessB] as $entity) {
            $em->persist($entity);
        }
        $sessionRepo->save($sessionA1);
        $sessionRepo->save($sessionA2);
        $sessionRepo->save($sessionB1);
        $em->flush();
        $em->clear();

        $this->assertSessionRepositoryRoundTrip($sessionRepo, $sessionA1->id(), $tokenHashA1);

        // Load sessionA1 into IdentityMap AND schedule a new un-flushed sessionA3 before bulk revocation
        $loadedA1 = $sessionRepo->findById($sessionA1->id());
        self::assertNotNull($loadedA1);
        self::assertNull($loadedA1->revokedAt());

        $sessionA3 = InterviewAccessSession::issue(
            InterviewAccessSessionId::generate(),
            $loadedA1->interviewAccess(),
            $interviewA->id(),
            $alice->id(),
            AccessTokenHash::fromString(hash('sha256', 'sess-a3')),
            $t0,
        );
        $sessionRepo->save($sessionA3);

        $sessionRepo->revokeAllActiveByAccessId($accessA->id(), $t1, 'access_revoked');
        $em->flush();

        // In-memory IdentityMap entity and scheduled insertion must both be revoked
        self::assertSame('access_revoked', $loadedA1->revocationReason());
        self::assertNotNull($loadedA1->revokedAt());
        self::assertSame('access_revoked', $sessionA3->revocationReason());
        self::assertNotNull($sessionA3->revokedAt());

        // Reload from DB: A1, A2, A3 revoked; B1 still active!
        $em->clear();
        self::assertSame('access_revoked', $sessionRepo->findById($sessionA1->id())?->revocationReason());
        self::assertSame('access_revoked', $sessionRepo->findById($sessionA2->id())?->revocationReason());
        self::assertSame('access_revoked', $sessionRepo->findById($sessionA3->id())?->revocationReason());
        self::assertNull($sessionRepo->findById($sessionB1->id())?->revokedAt());
    }

    public function testEntryRepositoryIsolatesEntriesByInterviewId(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $entryRepo = $container->get(InterviewQuestionEntryRepository::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $alice = Collaborator::create(CollaboratorId::generate(), CollaboratorName::fromString('Alice Iso'), CollaboratorProfile::BACK, $now);
        $bob = Collaborator::create(CollaboratorId::generate(), CollaboratorName::fromString('Bob Iso'), CollaboratorProfile::FRONT, $now);

        $qData = new FrozenQuestionData(
            sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c5b11',
            sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c5b01',
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            questionLabel: 'Explain CQRS',
            roleTarget: 'ALL',
            required: true,
            displayOrder: 1,
        );

        $interviewA = Interview::open(InterviewId::generate(), $alice, InterviewPeriod::fromString('S1 2026'), $now, [$qData], $idGenerator, $now);
        $interviewB = Interview::open(InterviewId::generate(), $bob, InterviewPeriod::fromString('S1 2026'), $now, [$qData], $idGenerator, $now);

        foreach ([$alice, $bob, $interviewA, $interviewB, ...$interviewA->entries(), ...$interviewB->entries()] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $em->clear();

        $entryAId = $interviewA->entries()[0]->id();
        $foundOwn = $entryRepo->findByIdAndInterviewId($entryAId, $interviewA->id());
        self::assertNotNull($foundOwn);
        self::assertTrue($entryAId->equals($foundOwn->id()));

        // Updating and saving via repository persists collaboratorAnswer
        $foundOwn->updateCollaboratorAnswer('Alice prepared answer', $now);
        $entryRepo->save($foundOwn);
        $em->flush();
        $em->clear();

        self::assertSame('Alice prepared answer', $entryRepo->findByIdAndInterviewId($entryAId, $interviewA->id())?->collaboratorAnswer());

        // Strict isolation: querying Alice's entryId with Bob's interviewId returns null
        self::assertNull($entryRepo->findByIdAndInterviewId($entryAId, $interviewB->id()));
        self::assertNull($entryRepo->findByIdAndInterviewId(InterviewQuestionEntryId::generate(), $interviewA->id()));
    }

    public function testDbalCollaboratorInterviewFinderEnforcesSqlTightnessAcrossAllFeedbackVisibilities(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $connection = $container->get(Connection::class);
        $finder = $container->get(CollaboratorInterviewFinderInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $alice = Collaborator::create(CollaboratorId::generate(), CollaboratorName::fromString('Alice Tight'), CollaboratorProfile::BACK, $now);
        $interview = Interview::open(
            InterviewId::generate(),
            $alice,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [
                new FrozenQuestionData('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5c11', '01944c9b-2d4f-7b2a-9e21-8f2a1d3c5c01', 'Theme 1', 1, 'Question NONE', 'ALL', true, 1),
                new FrozenQuestionData('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5c12', '01944c9b-2d4f-7b2a-9e21-8f2a1d3c5c01', 'Theme 1', 1, 'Question DRAFT', 'ALL', true, 2),
                new FrozenQuestionData('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5c13', '01944c9b-2d4f-7b2a-9e21-8f2a1d3c5c01', 'Theme 1', 1, 'Question SHARED', 'ALL', false, 3),
            ],
            $idGenerator,
            $now,
        );
        $access = InterviewAccess::generate(InterviewAccessId::generate(), $interview, AccessTokenHash::fromString(hash('sha256', 'tight-tok')), 'hash', null, $now);
        $session = InterviewAccessSession::issue(InterviewAccessSessionId::generate(), $access, $interview->id(), $alice->id(), AccessTokenHash::fromString(hash('sha256', 'tight-sess')), $now);

        foreach ([$alice, $interview, ...$interview->entries(), $access, $session] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $em->clear();

        [$entryNone, $entryDraft, $entryShared] = $interview->entries();

        // Populate sensitive lead_feedback_draft, private_note, and lead_feedback_shared across all 3 visibility modes
        $connection->executeStatement(
            "UPDATE interview_question_entries SET lead_feedback_visibility = 'NONE', lead_feedback_draft = 'SECRET_DRAFT_NONE', lead_feedback_shared = 'LEAK_GUARD_NONE', private_note = 'SECRET_PRIVATE_NONE' WHERE id = :id",
            ['id' => $entryNone->id()->toString()],
        );
        $connection->executeStatement(
            "UPDATE interview_question_entries SET lead_feedback_visibility = 'DRAFT', lead_feedback_draft = 'SECRET_DRAFT_IN_PROGRESS', lead_feedback_shared = 'LEAK_GUARD_DRAFT', private_note = 'SECRET_PRIVATE_DRAFT' WHERE id = :id",
            ['id' => $entryDraft->id()->toString()],
        );
        $connection->executeStatement(
            "UPDATE interview_question_entries SET lead_feedback_visibility = 'SHARED', lead_feedback_draft = 'SECRET_DRAFT_SHARED', lead_feedback_shared = 'Approved shared feedback', private_note = 'SECRET_PRIVATE_SHARED' WHERE id = :id",
            ['id' => $entryShared->id()->toString()],
        );

        $view = $finder->findByInterviewId($interview->id());
        self::assertNotNull($view);
        self::assertCount(3, $view->questions);

        // NONE -> NONE + sharedFeedback = null (even though DB column has LEAK_GUARD_NONE)
        self::assertSame(CollaboratorFeedbackStatus::NONE, $view->questions[0]->feedbackStatus);
        self::assertNull($view->questions[0]->sharedFeedback);

        // DRAFT -> IN_PROGRESS + sharedFeedback = null (zero draft content)
        self::assertSame(CollaboratorFeedbackStatus::IN_PROGRESS, $view->questions[1]->feedbackStatus);
        self::assertNull($view->questions[1]->sharedFeedback);

        // SHARED -> SHARED + approved shared feedback only
        self::assertSame(CollaboratorFeedbackStatus::SHARED, $view->questions[2]->feedbackStatus);
        self::assertSame('Approved shared feedback', $view->questions[2]->sharedFeedback);

        // Entire serialized projection must contain ZERO draft or private_note content
        $serialized = json_encode($view, \JSON_THROW_ON_ERROR);
        foreach ([
            'SECRET_DRAFT_NONE',
            'LEAK_GUARD_NONE',
            'SECRET_PRIVATE_NONE',
            'SECRET_DRAFT_IN_PROGRESS',
            'LEAK_GUARD_DRAFT',
            'SECRET_PRIVATE_DRAFT',
            'SECRET_DRAFT_SHARED',
            'SECRET_PRIVATE_SHARED',
        ] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $serialized);
        }

        // Single-entry lookup obeys exact same tightness and isolation
        $singleDraft = $finder->findEntryByIdAndInterviewId($entryDraft->id(), $interview->id());
        self::assertNotNull($singleDraft);
        self::assertSame(CollaboratorFeedbackStatus::IN_PROGRESS, $singleDraft->feedbackStatus);
        self::assertNull($singleDraft->sharedFeedback);
        self::assertNull($finder->findEntryByIdAndInterviewId($entryDraft->id(), InterviewId::generate()));

        // Session metadata finder
        $metadata = $finder->findSessionMetadataById($session->id());
        self::assertNotNull($metadata);
        self::assertSame('2026-03-01T10:30:00+00:00', $metadata->expiresAt->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-03-01T12:00:00+00:00', $metadata->absoluteExpiresAt->format(\DateTimeInterface::ATOM));
        self::assertNull($finder->findSessionMetadataById(InterviewAccessSessionId::generate()));
        self::assertNull($finder->findByInterviewId(InterviewId::generate()));
    }

    private function assertSessionRepositoryRoundTrip(
        InterviewAccessSessionRepository $sessionRepo,
        InterviewAccessSessionId $sessionId,
        AccessTokenHash $tokenHash,
    ): void {
        $byId = $sessionRepo->findById($sessionId);
        self::assertNotNull($byId);
        self::assertTrue($sessionId->equals($byId->id()));
        self::assertTrue($tokenHash->equals($byId->tokenHash()));

        $byHash = $sessionRepo->findByTokenHash($tokenHash);
        self::assertNotNull($byHash);
        self::assertTrue($sessionId->equals($byHash->id()));

        self::assertNull($sessionRepo->findById(InterviewAccessSessionId::generate()));
        self::assertNull($sessionRepo->findByTokenHash(AccessTokenHash::fromString(hash('sha256', 'unknown-session'))));
    }
}
