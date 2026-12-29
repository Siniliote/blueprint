<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionThemeSummary;
use App\QuestionCatalog\Application\Listing\QuestionThemeSummaryDataLoaderInterface;
use App\QuestionCatalog\Application\Query\SearchQuestionsQuery;
use App\QuestionCatalog\Application\Query\SearchQuestionsQueryHandler;
use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Exception\InvalidThemeIdException;
use App\QuestionCatalog\Domain\Listing\QuestionListProviderInterface;
use App\QuestionCatalog\Domain\Listing\QuestionSearchCriteria;
use App\QuestionCatalog\Domain\Listing\QuestionSortField;
use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\Security\LeadAccessPermissionStrategy;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\TestCase;

final class SearchQuestionsQueryHandlerTest extends TestCase
{
    public function testExecutesStepsInStrictOrderDeduplicatesThemeIdsAndEnrichesItems(): void
    {
        $now = new \DateTimeImmutable('2026-02-01T10:00:00+02:00');
        $theme = QuestionTheme::create(
            ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            ThemeName::fromString('Architecture'),
            DisplayOrder::fromInt(1),
            $now,
        );
        $q1 = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11'),
            $theme,
            QuestionLabel::fromString('Explain CQRS'),
            RoleTarget::BACK,
            true,
            DisplayOrder::fromInt(1),
            $now,
        );
        $q2 = Question::create(
            QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12'),
            $theme,
            QuestionLabel::fromString('Explain DDD'),
            RoleTarget::ALL,
            false,
            DisplayOrder::fromInt(2),
            $now,
        );

        /** @var list<string> $callOrder */
        $callOrder = [];
        $capturedCriteria = null;
        $capturedPage = null;
        $capturedSort = null;

        $provider = new class([$q1, $q2], $callOrder, $capturedCriteria, $capturedPage, $capturedSort) implements QuestionListProviderInterface {
            /**
             * @param list<Question>           $questions
             * @param list<string>             $callOrder
             * @param ?Sort<QuestionSortField> $capturedSort
             */
            public function __construct(
                private readonly array $questions,
                private array &$callOrder,
                private ?QuestionSearchCriteria &$capturedCriteria,
                private ?Page &$capturedPage,
                private ?Sort &$capturedSort,
            ) {
            }

            public function search(QuestionSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->callOrder[] = 'provider.search';
                $this->capturedCriteria = $criteria;
                $this->capturedPage = $page;
                $this->capturedSort = $sort;

                return new PaginatedResult($this->questions, 7, $page);
            }
        };

        $preloadCalls = 0;
        /** @var list<string> $preloadedIds */
        $preloadedIds = [];

        $dataLoader = new class($callOrder, $preloadCalls, $preloadedIds, $theme->id()->toString()) implements QuestionThemeSummaryDataLoaderInterface {
            /**
             * @param list<string> $callOrder
             * @param list<string> $preloadedIds
             */
            public function __construct(
                private array &$callOrder,
                private int &$preloadCalls,
                private array &$preloadedIds,
                private readonly string $themeId,
            ) {
            }

            public function preload(array $ids): void
            {
                $this->callOrder[] = 'dataloader.preload';
                ++$this->preloadCalls;
                $this->preloadedIds = $ids;
            }

            public function resolve(int|string $id): QuestionThemeSummary
            {
                $this->callOrder[] = 'dataloader.resolve:'.$id;

                return new QuestionThemeSummary(
                    id: $this->themeId,
                    name: 'Architecture',
                    status: 'VISIBLE',
                    displayOrder: 1,
                );
            }
        };

        $handler = new SearchQuestionsQueryHandler($this->createGuard(), $provider, $dataLoader);

        $response = $handler(new SearchQuestionsQuery(
            actor: $this->makeLeadSubject(),
            searchText: "\u{00A0}  cqrs  \u{00A0}",
            roleTarget: 'BACK',
            themeId: $theme->id()->toString(),
            status: 'ACTIVE',
            required: true,
            page: 2,
            limit: 15,
            sorting: 'label',
            orderBy: 'desc',
        ));

        self::assertSame(
            [
                'provider.search',
                'dataloader.preload',
                'dataloader.resolve:'.$theme->id()->toString(),
                'dataloader.resolve:'.$theme->id()->toString(),
            ],
            $callOrder,
        );
        self::assertSame(1, $preloadCalls);
        // Both questions share the same theme, so preload receives deduplicated list of length 1
        self::assertSame([$theme->id()->toString()], $preloadedIds);

        self::assertNotNull($capturedCriteria);
        self::assertSame('cqrs', $capturedCriteria->searchText);
        self::assertSame(RoleTarget::BACK, $capturedCriteria->roleTarget);
        self::assertTrue($theme->id()->equals($capturedCriteria->themeId ?? ThemeId::generate()));
        self::assertSame(QuestionStatus::ACTIVE, $capturedCriteria->status);
        self::assertTrue($capturedCriteria->required);
        self::assertTrue($capturedCriteria->leadAccess);

        self::assertNotNull($capturedPage);
        self::assertSame(2, $capturedPage->number);
        self::assertSame(15, $capturedPage->limit);

        self::assertNotNull($capturedSort);
        self::assertSame(QuestionSortField::LABEL, $capturedSort->field);
        self::assertSame(SortDirection::DESC, $capturedSort->direction);

        self::assertSame(7, $response->total);
        self::assertCount(2, $response->items);
        self::assertSame('Architecture', $response->items[0]->themeName);
        self::assertSame('VISIBLE', $response->items[0]->themeStatus);
        self::assertSame(1, $response->items[0]->themeDisplayOrder);
        self::assertSame('2026-02-01T08:00:00+00:00', $response->items[0]->createdAt);
    }

    public function testNormalizesBlankSearchTextToNullAndHandlesEmptyResult(): void
    {
        $capturedCriteria = null;
        $provider = new class($capturedCriteria) implements QuestionListProviderInterface {
            public function __construct(private ?QuestionSearchCriteria &$capturedCriteria)
            {
            }

            public function search(QuestionSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->capturedCriteria = $criteria;

                return new PaginatedResult([], 0, $page);
            }
        };

        $dataLoader = new class implements QuestionThemeSummaryDataLoaderInterface {
            /** @var list<string> */
            public array $lastIds = ['sentinel'];

            public function preload(array $ids): void
            {
                $this->lastIds = $ids;
            }

            public function resolve(int|string $id): QuestionThemeSummary
            {
                return new QuestionThemeSummary((string) $id, '', '', 0);
            }
        };

        $handler = new SearchQuestionsQueryHandler($this->createGuard(), $provider, $dataLoader);
        $response = $handler(new SearchQuestionsQuery(
            actor: $this->makeLeadSubject(),
            searchText: "\u{00A0}   \u{00A0}",
        ));

        self::assertNotNull($capturedCriteria);
        self::assertNull($capturedCriteria->searchText);
        self::assertNull($capturedCriteria->roleTarget);
        self::assertNull($capturedCriteria->themeId);
        self::assertNull($capturedCriteria->status);
        self::assertNull($capturedCriteria->required);
        self::assertTrue($capturedCriteria->leadAccess);
        self::assertSame([], $dataLoader->lastIds);
        self::assertSame(0, $response->total);
        self::assertSame([], $response->items);
    }

    public function testRejectsUnauthorizedActorBeforeCallingProvider(): void
    {
        $providerCalled = false;
        $provider = new class($providerCalled) implements QuestionListProviderInterface {
            public function __construct(private bool &$providerCalled)
            {
            }

            public function search(QuestionSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->providerCalled = true;

                return new PaginatedResult([], 0, $page);
            }
        };
        $dataLoader = new class implements QuestionThemeSummaryDataLoaderInterface {
            public function preload(array $ids): void
            {
            }

            public function resolve(int|string $id): QuestionThemeSummary
            {
                return new QuestionThemeSummary((string) $id, '', '', 0);
            }
        };

        $handler = new SearchQuestionsQueryHandler($this->createGuard(), $provider, $dataLoader);
        $collaborator = new AuthenticatedSubject(
            identifier: 'collab@example.com',
            permissions: new PermissionSet(new Permission(QuestionCatalogPermissionNode::Question, Action::Read)),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::COLLABORATOR)),
        );

        try {
            $handler(new SearchQuestionsQuery(actor: $collaborator));
            self::fail('Expected AccessDeniedException.');
        } catch (AccessDeniedException) {
            self::assertFalse($providerCalled);
        }
    }

    public function testRejectsInvalidFilterScalars(): void
    {
        $provider = new class implements QuestionListProviderInterface {
            public function search(QuestionSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                return new PaginatedResult([], 0, $page);
            }
        };
        $dataLoader = new class implements QuestionThemeSummaryDataLoaderInterface {
            public function preload(array $ids): void
            {
            }

            public function resolve(int|string $id): QuestionThemeSummary
            {
                return new QuestionThemeSummary((string) $id, '', '', 0);
            }
        };

        $handler = new SearchQuestionsQueryHandler($this->createGuard(), $provider, $dataLoader);
        $lead = $this->makeLeadSubject();

        try {
            $handler(new SearchQuestionsQuery(actor: $lead, roleTarget: 'INVALID'));
            self::fail('Expected InvalidArgumentException for invalid roleTarget.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Invalid role target', $e->getMessage());
        }

        try {
            $handler(new SearchQuestionsQuery(actor: $lead, status: 'INVALID'));
            self::fail('Expected InvalidArgumentException for invalid status.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Invalid question status', $e->getMessage());
        }

        $this->expectException(InvalidThemeIdException::class);
        $handler(new SearchQuestionsQuery(actor: $lead, themeId: 'not-a-uuid'));
    }

    private function createGuard(): AuthorizationGuard
    {
        return new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new LeadAccessPermissionStrategy(),
        ]));
    }

    private function makeLeadSubject(): AuthenticatedSubject
    {
        return new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet(new Permission(QuestionCatalogPermissionNode::Question, Action::Read)),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );
    }
}
