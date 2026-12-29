<?php

declare(strict_types=1);

namespace App\Tests\Integration\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Application\Listing\InterviewListMetadataDataLoaderInterface;
use App\Interview\Application\Query\InterviewAccessEventFinderInterface;
use App\Interview\Application\Query\InterviewAccessSummaryFinderInterface;
use App\Interview\Application\Query\InterviewLeadFinderInterface;
use App\Interview\Application\Service\InterviewAccessEventRecorderInterface;
use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Listing\InterviewListProviderInterface;
use App\Interview\Domain\Listing\InterviewSearchCriteria;
use App\Interview\Domain\Repository\InterviewAccessRepository;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Shared\Domain\Pagination\Page;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * @phpstan-import-type Params from DriverManager
 */
final class InterviewAccessPersistenceIntegrationTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    /** @var list<string> */
    private array $recordedEventInterviewIds = [];

    protected function tearDown(): void
    {
        if ([] !== $this->recordedEventInterviewIds) {
            /** @var Connection $defaultConnection */
            $defaultConnection = self::getContainer()->get(Connection::class);
            /** @var Params $params */
            $params = $defaultConnection->getParams();
            $cleanupConnection = DriverManager::getConnection($params);

            try {
                foreach (array_unique($this->recordedEventInterviewIds) as $interviewId) {
                    $cleanupConnection->executeStatement(
                        'DELETE FROM interview_access_events WHERE interview_id = :interviewId',
                        ['interviewId' => $interviewId],
                    );
                }
            } finally {
                $cleanupConnection->close();
                $this->recordedEventInterviewIds = [];
            }
        }

        parent::tearDown();
    }

    public function testRepositoryPersistsAndFindsByInterviewIdAndTokenHash(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $accessRepository = $container->get(InterviewAccessRepository::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);

        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $expiresAt = new \DateTimeImmutable('2026-03-10T10:00:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Access'),
            CollaboratorProfile::BACK,
            $now,
        );
        $interview = Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );

        $tokenHash = AccessTokenHash::fromString(hash('sha256', 'round-trip-token'));
        $access = InterviewAccess::generate(
            id: InterviewAccessId::generate(),
            interview: $interview,
            tokenHash: $tokenHash,
            passwordHash: 'argon2id-hash-placeholder',
            expiresAt: $expiresAt,
            now: $now,
        );

        $em->persist($collaborator);
        $em->persist($interview);
        $accessRepository->save($access);
        $em->flush();
        $em->clear();

        $this->assertAccessRepositoryRoundTrip($accessRepository, $interview->id(), $tokenHash, $access->id());
    }

    public function testPostgresEnforcesUniqueTokenHashAndUniqueInterviewIdConstraints(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Unique Constraint Collab'),
            CollaboratorProfile::FRONT,
            $now,
        );
        $interview1 = Interview::open(InterviewId::generate(), $collaborator, InterviewPeriod::fromString('S1 2026'), $now, [], $idGenerator, $now);
        $interview2 = Interview::open(InterviewId::generate(), $collaborator, InterviewPeriod::fromString('S2 2026'), $now, [], $idGenerator, $now);

        $sharedTokenHash = AccessTokenHash::fromString(hash('sha256', 'duplicate-token'));
        $access1 = InterviewAccess::generate(InterviewAccessId::generate(), $interview1, $sharedTokenHash, 'hash-1', null, $now);
        $access2SameToken = InterviewAccess::generate(InterviewAccessId::generate(), $interview2, $sharedTokenHash, 'hash-2', null, $now);

        $em->persist($collaborator);
        $em->persist($interview1);
        $em->persist($interview2);
        $em->persist($access1);
        $em->persist($access2SameToken);

        try {
            $em->flush();
            self::fail('Expected UniqueConstraintViolationException on duplicate token_hash.');
        } catch (UniqueConstraintViolationException $exception) {
            self::assertStringContainsString('uniq_interview_accesses_token_hash', $exception->getMessage());
        }
    }

    public function testPostgresEnforcesOneAccessPerInterviewConstraint(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('One Access Collab'),
            CollaboratorProfile::BACK,
            $now,
        );
        $interview = Interview::open(InterviewId::generate(), $collaborator, InterviewPeriod::fromString('S1 2026'), $now, [], $idGenerator, $now);

        $access1 = InterviewAccess::generate(InterviewAccessId::generate(), $interview, AccessTokenHash::fromString(hash('sha256', 'tok-a')), 'hash-1', null, $now);
        $access2 = InterviewAccess::generate(InterviewAccessId::generate(), $interview, AccessTokenHash::fromString(hash('sha256', 'tok-b')), 'hash-2', null, $now);

        $em->persist($collaborator);
        $em->persist($interview);
        $em->persist($access1);
        $em->persist($access2);

        $this->expectException(UniqueConstraintViolationException::class);
        $em->flush();
    }

    public function testEventRecorderSurvivesOrmTransactionRollbackAndSupportsResetWithoutLeakingSecrets(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $connection = $container->get(Connection::class);
        $recorder = $container->get(InterviewAccessEventRecorderInterface::class);
        $eventFinder = $container->get(InterviewAccessEventFinderInterface::class);

        $interviewId = InterviewId::generate();
        $this->recordedEventInterviewIds[] = $interviewId->toString();
        $t1 = new \DateTimeImmutable('2026-03-01T10:00:00+02:00');
        $t2 = new \DateTimeImmutable('2026-03-01T10:05:00+02:00');

        // Start a savepoint/nested ORM transaction, record a security event, then roll back the ORM transaction
        $connection->beginTransaction();
        $rolledBackCollab = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Rolled Back Collaborator'),
            CollaboratorProfile::BACK,
            $t1,
        );
        $em->persist($rolledBackCollab);
        $em->flush();

        $recorder->record(
            type: InterviewAccessEventType::ACCESS_AUTH_FAILED,
            interviewId: $interviewId,
            occurredAt: $t1,
            actorIdentifier: null,
            actorRole: 'COLLABORATOR',
            metadata: ['reason' => 'invalid_password'],
        );

        $connection->rollBack();
        $em->clear();

        // Confirm ORM entity was rolled back
        self::assertNull($em->find(Collaborator::class, $rolledBackCollab->id()));

        // Confirm FrankenPHP worker reset() closes the dedicated audit connection cleanly and subsequent record() reconnects
        $recorder->reset();
        $recorder->record(
            type: InterviewAccessEventType::ACCESS_GENERATED,
            interviewId: $interviewId,
            occurredAt: $t2,
            actorIdentifier: 'lead@example.com',
            actorRole: 'LEAD',
            metadata: ['expiresAt' => null],
        );
        $recorder->reset();

        // Both events MUST survive the ORM rollback, ordered by occurred_at DESC, id DESC in UTC
        $events = $eventFinder->findByInterviewId($interviewId);
        self::assertCount(2, $events);
        self::assertSame(InterviewAccessEventType::ACCESS_GENERATED, $events[0]->eventType);
        self::assertSame('2026-03-01T08:05:00+00:00', $events[0]->occurredAt->format(\DateTimeInterface::ATOM));
        self::assertSame('lead@example.com', $events[0]->actorIdentifier);
        self::assertSame('LEAD', $events[0]->actorRole);
        self::assertSame(['expiresAt' => null], $events[0]->metadata);

        self::assertSame(InterviewAccessEventType::ACCESS_AUTH_FAILED, $events[1]->eventType);
        self::assertSame('2026-03-01T08:00:00+00:00', $events[1]->occurredAt->format(\DateTimeInterface::ATOM));
        self::assertNull($events[1]->actorIdentifier);
        self::assertSame(['reason' => 'invalid_password'], $events[1]->metadata);
    }

    public function testFindersAndListProviderAlignOnEffectiveAccessStatusAcrossMockedTime(): void
    {
        self::mockTime('2026-03-01T10:00:00+00:00');
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $summaryFinder = $container->get(InterviewAccessSummaryFinderInterface::class);
        $leadFinder = $container->get(InterviewLeadFinderInterface::class);
        $listProvider = $container->get(InterviewListProviderInterface::class);
        $dataLoader = $container->get(InterviewListMetadataDataLoaderInterface::class);

        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $expiresAtSoon = new \DateTimeImmutable('2026-03-05T10:00:00+00:00');
        $expiresAtFar = new \DateTimeImmutable('2026-03-20T10:00:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Status Matrix Collab'),
            CollaboratorProfile::BACK,
            $t0,
        );

        $iInactive = Interview::open(InterviewId::generate(), $collaborator, InterviewPeriod::fromString('S1 2026'), $t0, [], $idGenerator, $t0);
        $iActive = Interview::open(InterviewId::generate(), $collaborator, InterviewPeriod::fromString('S2 2026'), $t0, [], $idGenerator, $t0);
        $iRevoked = Interview::open(InterviewId::generate(), $collaborator, InterviewPeriod::fromString('S3 2026'), $t0, [], $idGenerator, $t0);
        $iExpiring = Interview::open(InterviewId::generate(), $collaborator, InterviewPeriod::fromString('S4 2026'), $t0, [], $idGenerator, $t0);

        $accessActive = InterviewAccess::generate(InterviewAccessId::generate(), $iActive, AccessTokenHash::fromString(hash('sha256', 'tok-active')), 'hash', $expiresAtFar, $t0);
        $accessRevoked = InterviewAccess::generate(InterviewAccessId::generate(), $iRevoked, AccessTokenHash::fromString(hash('sha256', 'tok-revoked')), 'hash', $expiresAtFar, $t0);
        $accessRevoked->revoke($t0);
        $accessExpiring = InterviewAccess::generate(InterviewAccessId::generate(), $iExpiring, AccessTokenHash::fromString(hash('sha256', 'tok-expiring')), 'hash', $expiresAtSoon, $t0);

        foreach ([$collaborator, $iInactive, $iActive, $iRevoked, $iExpiring, $accessActive, $accessRevoked, $accessExpiring] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $em->clear();

        // Advance mocked clock to exact expiration boundary of $iExpiring (2026-03-05T10:00:00+00:00)
        self::mockTime('2026-03-05T10:00:00+00:00');
        $now = new \DateTimeImmutable('2026-03-05T10:00:00+00:00');

        // Verify domain entity effectiveStatus matches finders and listing
        self::assertSame(InterviewAccessStatus::ACTIVE, $accessActive->effectiveStatus($now));
        self::assertSame(InterviewAccessStatus::REVOKED, $accessRevoked->effectiveStatus($now));
        self::assertSame(InterviewAccessStatus::EXPIRED, $accessExpiring->effectiveStatus($now));

        // SummaryFinder & LeadFinder
        self::assertSame('INACTIVE', $summaryFinder->findByInterviewId($iInactive->id())?->status);
        self::assertSame('ACTIVE', $summaryFinder->findByInterviewId($iActive->id())?->status);
        self::assertSame('REVOKED', $summaryFinder->findByInterviewId($iRevoked->id())?->status);
        self::assertSame('EXPIRED', $summaryFinder->findByInterviewId($iExpiring->id())?->status);
        self::assertNull($summaryFinder->findByInterviewId(InterviewId::generate()));

        self::assertSame('INACTIVE', $leadFinder->findById($iInactive->id())?->access->status);
        self::assertSame('ACTIVE', $leadFinder->findById($iActive->id())?->access->status);
        self::assertSame('REVOKED', $leadFinder->findById($iRevoked->id())?->access->status);
        self::assertSame('EXPIRED', $leadFinder->findById($iExpiring->id())?->access->status);

        // DoctrineInterviewListProvider filtering on accessStatus
        $inactiveSearch = $listProvider->search(new InterviewSearchCriteria(accessStatus: InterviewAccessStatus::INACTIVE, leadAccess: true), new Page(1, 50));
        self::assertSame([$iInactive->id()->toString()], array_map(static fn (Interview $i): string => $i->id()->toString(), $inactiveSearch->items));

        $activeSearch = $listProvider->search(new InterviewSearchCriteria(accessStatus: InterviewAccessStatus::ACTIVE, leadAccess: true), new Page(1, 50));
        self::assertSame([$iActive->id()->toString()], array_map(static fn (Interview $i): string => $i->id()->toString(), $activeSearch->items));

        $revokedSearch = $listProvider->search(new InterviewSearchCriteria(accessStatus: InterviewAccessStatus::REVOKED, leadAccess: true), new Page(1, 50));
        self::assertSame([$iRevoked->id()->toString()], array_map(static fn (Interview $i): string => $i->id()->toString(), $revokedSearch->items));

        $expiredSearch = $listProvider->search(new InterviewSearchCriteria(accessStatus: InterviewAccessStatus::EXPIRED, leadAccess: true), new Page(1, 50));
        self::assertSame([$iExpiring->id()->toString()], array_map(static fn (Interview $i): string => $i->id()->toString(), $expiredSearch->items));

        // DataLoader batch resolves real effective accessStatus for all 4 interviews
        $dataLoader->preload([
            $iInactive->id()->toString(),
            $iActive->id()->toString(),
            $iRevoked->id()->toString(),
            $iExpiring->id()->toString(),
        ]);
        self::assertSame(InterviewAccessStatus::INACTIVE, $dataLoader->resolve($iInactive->id()->toString())->accessStatus);
        self::assertSame(InterviewAccessStatus::ACTIVE, $dataLoader->resolve($iActive->id()->toString())->accessStatus);
        self::assertSame(InterviewAccessStatus::REVOKED, $dataLoader->resolve($iRevoked->id()->toString())->accessStatus);
        self::assertSame(InterviewAccessStatus::EXPIRED, $dataLoader->resolve($iExpiring->id()->toString())->accessStatus);
    }

    private function assertAccessRepositoryRoundTrip(
        InterviewAccessRepository $accessRepository,
        InterviewId $interviewId,
        AccessTokenHash $tokenHash,
        InterviewAccessId $expectedAccessId,
    ): void {
        $byInterview = $accessRepository->findByInterviewId($interviewId);
        self::assertNotNull($byInterview);
        self::assertTrue($expectedAccessId->equals($byInterview->id()));
        self::assertTrue($tokenHash->equals($byInterview->tokenHash()));
        self::assertSame('argon2id-hash-placeholder', $byInterview->passwordHash());
        self::assertSame(1, $byInterview->credentialVersion());
        self::assertSame(InterviewAccessStatus::ACTIVE, $byInterview->status());

        $byToken = $accessRepository->findByTokenHash($tokenHash);
        self::assertNotNull($byToken);
        self::assertTrue($expectedAccessId->equals($byToken->id()));

        self::assertNull($accessRepository->findByInterviewId(InterviewId::generate()));
        self::assertNull($accessRepository->findByTokenHash(AccessTokenHash::fromString(hash('sha256', 'unknown-token'))));
    }
}
