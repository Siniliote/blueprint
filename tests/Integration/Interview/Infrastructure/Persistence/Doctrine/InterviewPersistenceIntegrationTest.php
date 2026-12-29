<?php

declare(strict_types=1);

namespace App\Tests\Integration\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Application\Command\CreateCollaboratorCommand;
use App\Interview\Application\Command\OpenInterviewCommand;
use App\Interview\Application\Listing\InterviewListMetadataDataLoaderInterface;
use App\Interview\Application\Query\CollaboratorFinderInterface;
use App\Interview\Application\Query\InterviewLeadFinderInterface;
use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Event\CollaboratorWasCreated;
use App\Interview\Domain\Event\InterviewWasOpened;
use App\Interview\Domain\Repository\CollaboratorRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class InterviewPersistenceIntegrationTest extends KernelTestCase
{
    public function testRepositoriesPersistRoundTripCustomTypesAndNormalizedUniqueness(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $collaboratorRepository = $container->get(CollaboratorRepository::class);
        $interviewRepository = $container->get(InterviewRepository::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);

        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $capturedAt = new \DateTimeImmutable('2026-03-01T09:59:00+00:00');

        $collaboratorId = CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7a01');
        $interviewId = InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7a11');

        $collaborator = Collaborator::create(
            id: $collaboratorId,
            displayName: CollaboratorName::fromString('Alice Martin'),
            profile: CollaboratorProfile::BACK,
            now: $now,
        );

        $interview = Interview::open(
            id: $interviewId,
            collaborator: $collaborator,
            period: InterviewPeriod::fromString('S1 2026'),
            templateCapturedAt: $capturedAt,
            frozenQuestions: [
                new FrozenQuestionData(
                    sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c7b11',
                    sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c7b01',
                    themeName: 'Architecture',
                    themeDisplayOrder: 1,
                    questionLabel: 'Explain CQRS',
                    roleTarget: 'BACK',
                    required: true,
                    displayOrder: 1,
                ),
            ],
            idGenerator: $idGenerator,
            now: $now,
        );

        $collaboratorRepository->save($collaborator);
        $interviewRepository->save($interview);
        $em->flush();
        $em->clear();

        // Reload via repository interfaces (custom DBAL types round-trip)
        $this->assertRepositoriesRoundTrip(
            $collaboratorRepository,
            $interviewRepository,
            $collaboratorId,
            $interviewId,
        );
    }

    private function assertRepositoriesRoundTrip(
        CollaboratorRepository $collaboratorRepository,
        InterviewRepository $interviewRepository,
        CollaboratorId $collaboratorId,
        InterviewId $interviewId,
    ): void {
        $loadedCollaborator = $collaboratorRepository->findById($collaboratorId);
        self::assertNotNull($loadedCollaborator);
        self::assertTrue($collaboratorId->equals($loadedCollaborator->id()));
        self::assertSame('Alice Martin', $loadedCollaborator->displayName()->toString());
        self::assertSame('alice martin', $loadedCollaborator->normalizedName());
        self::assertSame(CollaboratorProfile::BACK, $loadedCollaborator->profile());
        self::assertTrue($loadedCollaborator->isActive());

        $loadedInterview = $interviewRepository->findById($interviewId);
        self::assertNotNull($loadedInterview);
        self::assertTrue($interviewId->equals($loadedInterview->id()));
        self::assertTrue($collaboratorId->equals($loadedInterview->collaboratorId()));
        self::assertSame(CollaboratorProfile::BACK, $loadedInterview->collaboratorProfile());
        self::assertSame('S1 2026', $loadedInterview->period()->toString());
        self::assertSame('s1 2026', $loadedInterview->normalizedPeriod());
        self::assertSame(InterviewStatus::PREPARATION, $loadedInterview->status());
        self::assertNull($loadedInterview->lastCollaboratorAccessedAt());

        // Normalized uniqueness queries
        self::assertTrue($collaboratorRepository->existsByNormalizedName('alice martin'));
        self::assertFalse($collaboratorRepository->existsByNormalizedName('bob front'));

        self::assertTrue($interviewRepository->existsByCollaboratorAndNormalizedPeriod($collaboratorId, 's1 2026'));
        self::assertFalse($interviewRepository->existsByCollaboratorAndNormalizedPeriod($collaboratorId, 's2 2026'));
        self::assertFalse($interviewRepository->existsByCollaboratorAndNormalizedPeriod(CollaboratorId::generate(), 's1 2026'));

        // Missing IDs return null
        self::assertNull($collaboratorRepository->findById(CollaboratorId::generate()));
        self::assertNull($interviewRepository->findById(InterviewId::generate()));
    }

    public function testPostgresEnforcesCollaboratorNormalizedNameUniqueConstraint(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $first = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Martin'),
            CollaboratorProfile::BACK,
            $now,
        );
        $duplicate = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('  ALICE   martin  '),
            CollaboratorProfile::FRONT,
            $now,
        );

        $em->persist($first);
        $em->persist($duplicate);

        try {
            $em->flush();
            self::fail('Expected UniqueConstraintViolationException for uniq_collaborators_normalized_name.');
        } catch (UniqueConstraintViolationException $exception) {
            self::assertStringContainsString('uniq_collaborators_normalized_name', $exception->getMessage());
        }
    }

    public function testPostgresEnforcesInterviewCollaboratorPeriodUniqueConstraint(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Bob Front'),
            CollaboratorProfile::FRONT,
            $now,
        );
        $first = Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $duplicate = Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('  s1   2026 '),
            $now,
            [],
            $idGenerator,
            $now,
        );

        $em->persist($collaborator);
        $em->persist($first);
        $em->persist($duplicate);

        try {
            $em->flush();
            self::fail('Expected UniqueConstraintViolationException for uniq_interviews_collaborator_period.');
        } catch (UniqueConstraintViolationException $exception) {
            self::assertStringContainsString('uniq_interviews_collaborator_period', $exception->getMessage());
        }
    }

    public function testDbalCollaboratorAndInterviewLeadFindersFilterSortAndFormatUtc(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $connection = $container->get(Connection::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $collaboratorFinder = $container->get(CollaboratorFinderInterface::class);
        $interviewFinder = $container->get(InterviewLeadFinderInterface::class);

        $createdAt = new \DateTimeImmutable('2026-03-01T12:00:00+02:00');
        $capturedAt = new \DateTimeImmutable('2026-03-01T11:45:00+02:00');

        $aliceId = CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7c01');
        $bobId = CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7c02');

        $bob = Collaborator::create($bobId, CollaboratorName::fromString('Bob Front'), CollaboratorProfile::FRONT, $createdAt);
        $alice = Collaborator::create($aliceId, CollaboratorName::fromString('Alice Back'), CollaboratorProfile::BACK, $createdAt);

        $interviewId = InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7c11');
        $interview = Interview::open(
            id: $interviewId,
            collaborator: $alice,
            period: InterviewPeriod::fromString('S1 2026'),
            templateCapturedAt: $capturedAt,
            frozenQuestions: [
                new FrozenQuestionData(
                    sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c7d12',
                    sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c7d01',
                    themeName: 'Architecture',
                    themeDisplayOrder: 1,
                    questionLabel: 'Tied order high id',
                    roleTarget: 'BACK',
                    required: true,
                    displayOrder: 1,
                ),
                new FrozenQuestionData(
                    sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c7d11',
                    sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c7d01',
                    themeName: 'Architecture',
                    themeDisplayOrder: 1,
                    questionLabel: 'Tied order low id',
                    roleTarget: 'ALL',
                    required: false,
                    displayOrder: 1,
                ),
            ],
            idGenerator: $idGenerator,
            now: $createdAt,
        );

        $em->persist($bob);
        $em->persist($alice);
        $em->persist($interview);
        foreach ($interview->entries() as $entry) {
            $em->persist($entry);
        }
        $em->flush();
        $em->clear();

        // Mark Bob inactive directly via SQL to verify active=true / active=false filters
        $connection->executeStatement(
            'UPDATE collaborators SET active = FALSE WHERE id = :id',
            ['id' => $bobId->toString()],
        );

        // findAll unfiltered -> sorted by display_name ASC (Alice, Bob)
        $all = $collaboratorFinder->findAll();
        self::assertSame([$aliceId->toString(), $bobId->toString()], array_map(static fn ($v): string => $v->id, $all));

        // findAll(true) and findAll(false)
        $activeOnly = $collaboratorFinder->findAll(true);
        self::assertSame([$aliceId->toString()], array_map(static fn ($v): string => $v->id, $activeOnly));
        self::assertTrue($activeOnly[0]->active);

        $inactiveOnly = $collaboratorFinder->findAll(false);
        self::assertSame([$bobId->toString()], array_map(static fn ($v): string => $v->id, $inactiveOnly));
        self::assertFalse($inactiveOnly[0]->active);

        // findById on Collaborator -> UTC conversion from +02:00
        $aliceView = $collaboratorFinder->findById($aliceId);
        self::assertNotNull($aliceView);
        self::assertSame('Alice Back', $aliceView->displayName);
        self::assertSame('2026-03-01T10:00:00+00:00', $aliceView->createdAt);
        self::assertNull($collaboratorFinder->findById(CollaboratorId::generate()));

        // findById on Interview -> deterministic frozen entry order + access INACTIVE + UTC formatting
        $interviewView = $interviewFinder->findById($interviewId);
        self::assertNotNull($interviewView);
        self::assertSame($interviewId->toString(), $interviewView->id);
        self::assertSame($aliceId->toString(), $interviewView->collaboratorId);
        self::assertSame('Alice Back', $interviewView->collaboratorName);
        self::assertSame('BACK', $interviewView->collaboratorProfile);
        self::assertSame('S1 2026', $interviewView->period);
        self::assertSame('PREPARATION', $interviewView->status);
        self::assertSame('2026-03-01T09:45:00+00:00', $interviewView->templateCapturedAt);
        self::assertSame('2026-03-01T10:00:00+00:00', $interviewView->createdAt);
        self::assertSame('INACTIVE', $interviewView->access->status);
        self::assertNull($interviewView->access->expiresAt);
        self::assertNull($interviewView->access->revokedAt);
        self::assertNull($interviewView->access->lastAccessedAt);
        self::assertSame(
            ['Tied order low id', 'Tied order high id'],
            array_map(static fn ($q): string => $q->label, $interviewView->questions),
        );
        self::assertSame('NONE', $interviewView->questions[0]->leadFeedbackVisibility);
        self::assertNull($interviewFinder->findById(InterviewId::generate()));
    }

    public function testDbalInterviewListMetadataDataLoaderBatchLoadsEvictsAndResets(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $loader = $container->get(InterviewListMetadataDataLoaderInterface::class);

        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $alice = Collaborator::create(CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7e01'), CollaboratorName::fromString('Alice Back'), CollaboratorProfile::BACK, $now);
        $bob = Collaborator::create(CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7e02'), CollaboratorName::fromString('Bob Front'), CollaboratorProfile::FRONT, $now);
        $i1 = Interview::open(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7e11'), $alice, InterviewPeriod::fromString('S1 2026'), $now, [], $idGenerator, $now);
        $i2 = Interview::open(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c7e12'), $bob, InterviewPeriod::fromString('S1 2026'), $now, [], $idGenerator, $now);

        foreach ([$alice, $bob, $i1, $i2] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $em->clear();

        // Batch load both with duplicate IDs
        $loader->preload([$i1->id()->toString(), $i2->id()->toString(), $i1->id()->toString()]);

        $meta1 = $loader->resolve($i1->id()->toString());
        self::assertSame($alice->id()->toString(), $meta1->collaboratorId);
        self::assertSame('Alice Back', $meta1->collaboratorName);
        self::assertSame(InterviewAccessStatus::INACTIVE, $meta1->accessStatus);

        $meta2 = $loader->resolve($i2->id()->toString());
        self::assertSame($bob->id()->toString(), $meta2->collaboratorId);
        self::assertSame('Bob Front', $meta2->collaboratorName);
        self::assertSame(InterviewAccessStatus::INACTIVE, $meta2->accessStatus);

        // Second preload with only i2 evicts i1
        $loader->preload([$i2->id()->toString()]);
        try {
            $loader->resolve($i1->id()->toString());
            self::fail('Expected OutOfBoundsException for evicted interview i1.');
        } catch (\OutOfBoundsException) {
            // Expected
        }
        self::assertSame('Bob Front', $loader->resolve($i2->id()->toString())->collaboratorName);

        // Empty preload clears cache
        $loader->preload([]);
        try {
            $loader->resolve($i2->id()->toString());
            self::fail('Expected OutOfBoundsException after empty preload.');
        } catch (\OutOfBoundsException) {
            // Expected
        }

        // ResetInterface::reset() clears cache between FrankenPHP worker requests
        $loader->preload([$i1->id()->toString()]);
        self::assertSame('Alice Back', $loader->resolve($i1->id()->toString())->collaboratorName);

        $loader->reset();
        $this->expectException(\OutOfBoundsException::class);
        $loader->resolve($i1->id()->toString());
    }

    public function testDomainEventsArePublishedToAsyncMessengerTransport(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $commandBus = $container->get(CommandBusInterface::class);
        /** @var InMemoryTransport $asyncTransport */
        $asyncTransport = $container->get('messenger.transport.async');
        $asyncTransport->reset();

        $lead = new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet(
                new Permission(InterviewPermissionNode::Collaborator, Action::Create),
                new Permission(InterviewPermissionNode::Interview, Action::Create),
            ),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );

        $collaboratorId = CollaboratorId::generate()->toString();
        $interviewId = InterviewId::generate()->toString();

        $commandBus->dispatch(new CreateCollaboratorCommand($lead, $collaboratorId, 'Event Collab', 'BACK'));
        $commandBus->dispatch(new OpenInterviewCommand($lead, $interviewId, $collaboratorId, 'S1 2026'));

        $sent = $asyncTransport->getSent();
        self::assertCount(2, $sent);
        self::assertInstanceOf(CollaboratorWasCreated::class, $sent[0]->getMessage());
        self::assertInstanceOf(InterviewWasOpened::class, $sent[1]->getMessage());
    }
}
