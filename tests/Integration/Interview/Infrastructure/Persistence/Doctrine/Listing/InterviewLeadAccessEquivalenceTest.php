<?php

declare(strict_types=1);

namespace App\Tests\Integration\Interview\Infrastructure\Persistence\Doctrine\Listing;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Listing\InterviewListProviderInterface;
use App\Interview\Domain\Listing\InterviewSearchCriteria;
use App\Interview\Domain\Security\InterviewLeadPermissionStrategy;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Verifies strict parity between the in-memory scope strategy (InterviewLeadPermissionStrategy)
 * and the SQL listing filter (DoctrineInterviewListProvider / InterviewQueryBuilder::withLeadAccess).
 */
final class InterviewLeadAccessEquivalenceTest extends KernelTestCase
{
    /**
     * @param list<string> $expectedInterviewIds
     */
    #[DataProvider('provideLeadAccessScenarios')]
    public function testInMemoryStrategyMatchesSqlListingFilter(
        ?ActorRole $actorRole,
        array $expectedInterviewIds,
    ): void {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $listProvider = $container->get(InterviewListProviderInterface::class);
        $decisionMaker = $container->get(PermissionDecisionMaker::class);
        $strategy = $container->get(InterviewLeadPermissionStrategy::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);

        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $backCollab = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c8001'),
            CollaboratorName::fromString('Alice Back'),
            CollaboratorProfile::BACK,
            $now,
        );
        $frontCollab = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c8002'),
            CollaboratorName::fromString('Bob Front'),
            CollaboratorProfile::FRONT,
            $now,
        );

        $i1 = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c8011'),
            $backCollab,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $i2 = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c8012'),
            $frontCollab,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );

        $seededInterviews = [$i1, $i2];
        $em->persist($backCollab);
        $em->persist($frontCollab);
        foreach ($seededInterviews as $interview) {
            $em->persist($interview);
        }
        $em->flush();
        $em->clear();

        $permission = new Permission(InterviewPermissionNode::Interview, Action::Read);
        $scopes = null !== $actorRole
            ? new SecurityScopes(new ActorRoleScope($actorRole))
            : SecurityScopes::empty();

        $subject = new AuthenticatedSubject(
            identifier: 'actor@example.com',
            permissions: new PermissionSet($permission),
            scopes: $scopes,
        );

        // 1. SQL listing filter evaluation (including default leadAccess = false check when role missing)
        $criteria = null === $actorRole
            ? new InterviewSearchCriteria()
            : new InterviewSearchCriteria(leadAccess: $subject->scopes->get(ActorRoleScope::class)?->isLead() ?? false);

        $sqlResult = $listProvider->search(
            criteria: $criteria,
            page: new Page(1, 50),
        );
        $sqlIds = array_map(
            static fn (Interview $interview): string => $interview->id()->toString(),
            $sqlResult->items,
        );
        sort($sqlIds);

        // 2. In-memory strategy & PermissionDecisionMaker evaluation
        $strategyIds = [];
        $decisionMakerIds = [];
        $resource = new InterviewResourceContext();
        foreach ($seededInterviews as $interview) {
            if ($strategy->evaluate($subject, $permission, $resource)->granted) {
                $strategyIds[] = $interview->id()->toString();
            }
            if ($decisionMaker->decideOn($subject, $permission, $resource)->granted) {
                $decisionMakerIds[] = $interview->id()->toString();
            }
        }
        sort($strategyIds);
        sort($decisionMakerIds);
        sort($expectedInterviewIds);

        self::assertSame($expectedInterviewIds, $sqlIds);
        self::assertSame($strategyIds, $sqlIds);
        self::assertSame($decisionMakerIds, $sqlIds);
    }

    /**
     * @return iterable<string, array{?ActorRole, list<string>}>
     */
    public static function provideLeadAccessScenarios(): iterable
    {
        yield 'LEAD sees all interviews' => [
            ActorRole::LEAD,
            [
                '01944c9b-2d4f-7b2a-9e21-8f2a1d3c8011',
                '01944c9b-2d4f-7b2a-9e21-8f2a1d3c8012',
            ],
        ];

        yield 'COLLABORATOR sees zero interviews' => [
            ActorRole::COLLABORATOR,
            [],
        ];

        yield 'CTO sees zero interviews' => [
            ActorRole::CTO,
            [],
        ];

        yield 'missing ActorRoleScope sees zero interviews (fail-closed default leadAccess=false)' => [
            null,
            [],
        ];
    }
}
