<?php

declare(strict_types=1);

namespace App\Tests\Integration\Interview\Infrastructure\Security;

use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\AccessTokenHashType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\CollaboratorIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\CollaboratorNameType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewAccessEventIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewAccessIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewAccessSessionIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewPeriodType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewQuestionEntryIdType;
use App\Interview\Infrastructure\Problem\InterviewProblemType;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\Shared\Domain\Security\PermissionCatalog;
use App\Shared\Problem\ProblemTypeCatalog;
use App\User\Domain\Security\UserPermissionNode;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class InterviewContainerWiringTest extends KernelTestCase
{
    public function testPermissionCatalogRegistersUniqueInterviewNodesAlongsideExistingNodes(): void
    {
        self::bootKernel();

        $catalog = self::getContainer()->get(PermissionCatalog::class);

        self::assertSame(UserPermissionNode::User, $catalog->findNode('user'));
        self::assertSame(QuestionCatalogPermissionNode::Question, $catalog->findNode('question'));
        self::assertSame(InterviewPermissionNode::Collaborator, $catalog->findNode('collaborator'));
        self::assertSame(InterviewPermissionNode::Interview, $catalog->findNode('interview'));
        self::assertSame(InterviewPermissionNode::InterviewAccess, $catalog->findNode('interview_access'));
        self::assertSame(InterviewPermissionNode::CollaboratorInterview, $catalog->findNode('collaborator_interview'));

        $allValues = array_map(
            static fn ($node): string => $node->value(),
            $catalog->all(),
        );
        self::assertSame($allValues, array_values(array_unique($allValues)));
    }

    public function testCustomDbalTypesAreAutoRegistered(): void
    {
        self::bootKernel();

        $connection = self::getContainer()->get(Connection::class);
        $typeProvider = $connection->getConfiguration()->getTypeProvider();

        self::assertTrue($typeProvider->has(CollaboratorIdType::NAME));
        self::assertInstanceOf(CollaboratorIdType::class, $typeProvider->get(CollaboratorIdType::NAME));

        self::assertTrue($typeProvider->has(CollaboratorNameType::NAME));
        self::assertInstanceOf(CollaboratorNameType::class, $typeProvider->get(CollaboratorNameType::NAME));

        self::assertTrue($typeProvider->has(InterviewIdType::NAME));
        self::assertInstanceOf(InterviewIdType::class, $typeProvider->get(InterviewIdType::NAME));

        self::assertTrue($typeProvider->has(InterviewPeriodType::NAME));
        self::assertInstanceOf(InterviewPeriodType::class, $typeProvider->get(InterviewPeriodType::NAME));

        self::assertTrue($typeProvider->has(InterviewQuestionEntryIdType::NAME));
        self::assertInstanceOf(InterviewQuestionEntryIdType::class, $typeProvider->get(InterviewQuestionEntryIdType::NAME));

        self::assertTrue($typeProvider->has(InterviewAccessIdType::NAME));
        self::assertInstanceOf(InterviewAccessIdType::class, $typeProvider->get(InterviewAccessIdType::NAME));

        self::assertTrue($typeProvider->has(InterviewAccessEventIdType::NAME));
        self::assertInstanceOf(InterviewAccessEventIdType::class, $typeProvider->get(InterviewAccessEventIdType::NAME));

        self::assertTrue($typeProvider->has(AccessTokenHashType::NAME));
        self::assertInstanceOf(AccessTokenHashType::class, $typeProvider->get(AccessTokenHashType::NAME));

        self::assertTrue($typeProvider->has(InterviewAccessSessionIdType::NAME));
        self::assertInstanceOf(InterviewAccessSessionIdType::class, $typeProvider->get(InterviewAccessSessionIdType::NAME));
    }

    public function testProblemTypeCatalogAndIdGeneratorAreWired(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $problemCatalog = $container->get(ProblemTypeCatalog::class);

        foreach (InterviewProblemType::cases() as $problemType) {
            self::assertSame($problemType, $problemCatalog->findBySlug($problemType->slug()));
        }

        $idGenerator = $container->get(InterviewIdGenerator::class);
        self::assertFalse($idGenerator->nextCollaboratorId()->equals($idGenerator->nextCollaboratorId()));
        self::assertFalse($idGenerator->nextInterviewId()->equals($idGenerator->nextInterviewId()));
        self::assertFalse($idGenerator->nextQuestionEntryId()->equals($idGenerator->nextQuestionEntryId()));
        self::assertFalse($idGenerator->nextAccessId()->equals($idGenerator->nextAccessId()));
        self::assertFalse($idGenerator->nextAccessEventId()->equals($idGenerator->nextAccessEventId()));
        self::assertFalse($idGenerator->nextAccessSessionId()->equals($idGenerator->nextAccessSessionId()));
    }
}
