<?php

declare(strict_types=1);

namespace App\Tests\Integration\QuestionCatalog\Infrastructure\Persistence\Doctrine\Listing;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Listing\QuestionListProviderInterface;
use App\QuestionCatalog\Domain\Listing\QuestionSearchCriteria;
use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\Security\LeadAccessPermissionStrategy;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Verifies strict parity between the in-memory scope strategy (LeadAccessPermissionStrategy)
 * and the SQL listing filter (DoctrineQuestionListProvider / QuestionQueryBuilder).
 */
final class LeadAccessEquivalenceTest extends KernelTestCase
{
    /**
     * @param list<string> $expectedQuestionIds
     */
    #[DataProvider('provideLeadAccessScenarios')]
    public function testInMemoryStrategyMatchesSqlListingFilter(
        ?ActorRole $actorRole,
        array $expectedQuestionIds,
    ): void {
        self::bootKernel();

        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $listProvider = $container->get(QuestionListProviderInterface::class);
        $decisionMaker = $container->get(PermissionDecisionMaker::class);
        $strategy = $container->get(LeadAccessPermissionStrategy::class);

        $now = new \DateTimeImmutable('2026-02-01T10:00:00+00:00');
        $themeVisible = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f01'),
            ThemeName::fromString('Architecture'),
            DisplayOrder::fromInt(1),
            $now,
        );
        $themeHidden = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f02'),
            ThemeName::fromString('Legacy'),
            DisplayOrder::fromInt(2),
            $now,
        );
        $themeHidden->hide($now);

        $q1 = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f11'),
            $themeVisible,
            QuestionLabel::fromString('Explain hexagonal architecture'),
            RoleTarget::BACK,
            true,
            DisplayOrder::fromInt(1),
            $now,
        );
        $q2 = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f12'),
            $themeVisible,
            QuestionLabel::fromString('Explain CSS grid'),
            RoleTarget::FRONT,
            false,
            DisplayOrder::fromInt(2),
            $now,
        );
        $q3 = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f13'),
            $themeHidden,
            QuestionLabel::fromString('Deprecated SOAP question'),
            RoleTarget::ALL,
            false,
            DisplayOrder::fromInt(3),
            $now,
        );
        $q3->deactivate($now);

        $seededQuestions = [$q1, $q2, $q3];
        $em->persist($themeVisible);
        $em->persist($themeHidden);
        foreach ($seededQuestions as $question) {
            $em->persist($question);
        }
        $em->flush();
        $em->clear();

        $permission = new Permission(QuestionCatalogPermissionNode::Question, Action::Read);
        $scopes = null !== $actorRole
            ? new SecurityScopes(new ActorRoleScope($actorRole))
            : SecurityScopes::empty();

        $subject = new AuthenticatedSubject(
            identifier: 'actor@example.com',
            permissions: new PermissionSet($permission),
            scopes: $scopes,
        );

        // 1. SQL listing filter evaluation
        $sqlResult = $listProvider->search(
            criteria: new QuestionSearchCriteria(
                leadAccess: $subject->scopes->get(ActorRoleScope::class)?->isLead() ?? false,
            ),
            page: new Page(1, 50),
        );
        $sqlIds = array_map(
            static fn (Question $question): string => $question->id()->toString(),
            $sqlResult->items,
        );
        sort($sqlIds);

        // 2. In-memory strategy & PermissionDecisionMaker evaluation
        $strategyIds = [];
        $decisionMakerIds = [];
        $resource = new QuestionCatalogResourceContext();
        foreach ($seededQuestions as $question) {
            if ($strategy->evaluate($subject, $permission, $resource)->granted) {
                $strategyIds[] = $question->id()->toString();
            }
            if ($decisionMaker->decideOn($subject, $permission, $resource)->granted) {
                $decisionMakerIds[] = $question->id()->toString();
            }
        }
        sort($strategyIds);
        sort($decisionMakerIds);
        sort($expectedQuestionIds);

        self::assertSame($expectedQuestionIds, $sqlIds);
        self::assertSame($strategyIds, $sqlIds);
        self::assertSame($decisionMakerIds, $sqlIds);
    }

    /**
     * @return iterable<string, array{?ActorRole, list<string>}>
     */
    public static function provideLeadAccessScenarios(): iterable
    {
        yield 'LEAD sees all catalog questions' => [
            ActorRole::LEAD,
            [
                '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f11',
                '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f12',
                '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4f13',
            ],
        ];

        yield 'COLLABORATOR sees zero questions' => [
            ActorRole::COLLABORATOR,
            [],
        ];

        yield 'CTO sees zero questions' => [
            ActorRole::CTO,
            [],
        ];

        yield 'missing ActorRoleScope sees zero questions (fail-closed)' => [
            null,
            [],
        ];
    }
}
