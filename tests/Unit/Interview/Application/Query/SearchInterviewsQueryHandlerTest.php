<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewListMetadata;
use App\Interview\Application\Listing\InterviewListMetadataDataLoaderInterface;
use App\Interview\Application\Query\SearchInterviewsQuery;
use App\Interview\Application\Query\SearchInterviewsQueryHandler;
use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Exception\InvalidCollaboratorIdException;
use App\Interview\Domain\Exception\InvalidCollaboratorProfileException;
use App\Interview\Domain\Listing\InterviewListProviderInterface;
use App\Interview\Domain\Listing\InterviewSearchCriteria;
use App\Interview\Domain\Listing\InterviewSortField;
use App\Interview\Domain\Security\InterviewLeadPermissionStrategy;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\TestCase;

final class SearchInterviewsQueryHandlerTest extends TestCase
{
    public function testExecutesStepsInStrictOrderPreloadsMetadataAndEnrichesItemsInUtc(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T12:00:00+02:00');
        $collaborator = Collaborator::create(
            CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            CollaboratorName::fromString('Alice Martin'),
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

        $interview1 = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11'),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $interview2 = Interview::open(
            InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12'),
            $collaborator,
            InterviewPeriod::fromString('S2 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );

        /** @var list<string> $callOrder */
        $callOrder = [];
        $capturedCriteria = null;
        $capturedPage = null;
        $capturedSort = null;

        $provider = new class([$interview1, $interview2], $callOrder, $capturedCriteria, $capturedPage, $capturedSort) implements InterviewListProviderInterface {
            /**
             * @param list<Interview>           $interviews
             * @param list<string>              $callOrder
             * @param ?Sort<InterviewSortField> $capturedSort
             */
            public function __construct(
                private readonly array $interviews,
                private array &$callOrder,
                private ?InterviewSearchCriteria &$capturedCriteria,
                private ?Page &$capturedPage,
                private ?Sort &$capturedSort,
            ) {
            }

            public function search(InterviewSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->callOrder[] = 'provider.search';
                $this->capturedCriteria = $criteria;
                $this->capturedPage = $page;
                $this->capturedSort = $sort;

                return new PaginatedResult($this->interviews, 5, $page);
            }
        };

        $preloadCalls = 0;
        /** @var list<string> $preloadedIds */
        $preloadedIds = [];
        $dataLoader = new class($callOrder, $preloadCalls, $preloadedIds, $collaborator->id()->toString()) implements InterviewListMetadataDataLoaderInterface {
            /**
             * @param list<string> $callOrder
             * @param list<string> $preloadedIds
             */
            public function __construct(
                private array &$callOrder,
                private int &$preloadCalls,
                private array &$preloadedIds,
                private readonly string $collaboratorId,
            ) {
            }

            public function preload(array $ids): void
            {
                $this->callOrder[] = 'dataloader.preload';
                ++$this->preloadCalls;
                $this->preloadedIds = $ids;
            }

            public function resolve(int|string $id): InterviewListMetadata
            {
                $this->callOrder[] = 'dataloader.resolve:'.$id;

                return new InterviewListMetadata(
                    collaboratorId: $this->collaboratorId,
                    collaboratorName: 'Alice Martin',
                    accessStatus: InterviewAccessStatus::INACTIVE,
                );
            }
        };

        $handler = new SearchInterviewsQueryHandler($this->createGuard(), $provider, $dataLoader);

        $response = $handler(new SearchInterviewsQuery(
            actor: $this->makeLeadSubject(),
            collaboratorId: $collaborator->id()->toString(),
            profile: 'BACK',
            period: "\u{00A0}  2026  \u{00A0}",
            status: 'PREPARATION',
            accessStatus: 'INACTIVE',
            page: 2,
            limit: 10,
            sorting: 'period',
            orderBy: 'desc',
        ));

        self::assertSame(
            [
                'provider.search',
                'dataloader.preload',
                'dataloader.resolve:'.$interview1->id()->toString(),
                'dataloader.resolve:'.$interview2->id()->toString(),
            ],
            $callOrder,
        );
        self::assertSame(1, $preloadCalls);
        self::assertSame(
            [$interview1->id()->toString(), $interview2->id()->toString()],
            $preloadedIds,
        );

        self::assertNotNull($capturedCriteria);
        self::assertTrue($collaborator->id()->equals($capturedCriteria->collaboratorId ?? CollaboratorId::generate()));
        self::assertSame(CollaboratorProfile::BACK, $capturedCriteria->profile);
        self::assertSame('2026', $capturedCriteria->period);
        self::assertSame(InterviewStatus::PREPARATION, $capturedCriteria->status);
        self::assertSame(InterviewAccessStatus::INACTIVE, $capturedCriteria->accessStatus);
        self::assertTrue($capturedCriteria->leadAccess);

        self::assertNotNull($capturedPage);
        self::assertSame(2, $capturedPage->number);
        self::assertSame(10, $capturedPage->limit);

        self::assertNotNull($capturedSort);
        self::assertSame(InterviewSortField::PERIOD, $capturedSort->field);
        self::assertSame(SortDirection::DESC, $capturedSort->direction);

        self::assertSame(5, $response->total);
        self::assertCount(2, $response->items);
        self::assertSame($collaborator->id()->toString(), $response->items[0]->collaboratorId);
        self::assertSame('Alice Martin', $response->items[0]->collaboratorName);
        self::assertSame('INACTIVE', $response->items[0]->accessStatus);
        self::assertNull($response->items[0]->lastCollaboratorAccessedAt);
        self::assertSame('2026-03-01T10:00:00+00:00', $response->items[0]->createdAt);
        self::assertSame('2026-03-01T10:00:00+00:00', $response->items[0]->updatedAt);
    }

    public function testNormalizesBlankPeriodToNullAndHandlesEmptyResult(): void
    {
        $capturedCriteria = null;
        $provider = new class($capturedCriteria) implements InterviewListProviderInterface {
            public function __construct(private ?InterviewSearchCriteria &$capturedCriteria)
            {
            }

            public function search(InterviewSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->capturedCriteria = $criteria;

                return new PaginatedResult([], 0, $page);
            }
        };

        $dataLoader = new class implements InterviewListMetadataDataLoaderInterface {
            /** @var list<string> */
            public array $lastIds = ['sentinel'];

            public function preload(array $ids): void
            {
                $this->lastIds = $ids;
            }

            public function resolve(int|string $id): InterviewListMetadata
            {
                return new InterviewListMetadata((string) $id, '', InterviewAccessStatus::INACTIVE);
            }
        };

        $handler = new SearchInterviewsQueryHandler($this->createGuard(), $provider, $dataLoader);
        $response = $handler(new SearchInterviewsQuery(
            actor: $this->makeLeadSubject(),
            period: "\u{00A0}   \u{00A0}",
        ));

        self::assertNotNull($capturedCriteria);
        self::assertNull($capturedCriteria->collaboratorId);
        self::assertNull($capturedCriteria->profile);
        self::assertNull($capturedCriteria->period);
        self::assertNull($capturedCriteria->status);
        self::assertNull($capturedCriteria->accessStatus);
        self::assertTrue($capturedCriteria->leadAccess);
        self::assertSame([], $dataLoader->lastIds);
        self::assertSame(0, $response->total);
        self::assertSame([], $response->items);
    }

    public function testRejectsUnauthorizedActorBeforeCallingProvider(): void
    {
        $providerCalled = false;
        $provider = new class($providerCalled) implements InterviewListProviderInterface {
            public function __construct(private bool &$providerCalled)
            {
            }

            public function search(InterviewSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->providerCalled = true;

                return new PaginatedResult([], 0, $page);
            }
        };
        $dataLoader = new class implements InterviewListMetadataDataLoaderInterface {
            public function preload(array $ids): void
            {
            }

            public function resolve(int|string $id): InterviewListMetadata
            {
                return new InterviewListMetadata((string) $id, '', InterviewAccessStatus::INACTIVE);
            }
        };

        $handler = new SearchInterviewsQueryHandler($this->createGuard(), $provider, $dataLoader);
        $collaborator = new AuthenticatedSubject(
            identifier: 'collab@example.com',
            permissions: new PermissionSet(new Permission(InterviewPermissionNode::Interview, Action::Read)),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::COLLABORATOR)),
        );

        try {
            $handler(new SearchInterviewsQuery(actor: $collaborator));
            self::fail('Expected AccessDeniedException.');
        } catch (AccessDeniedException) {
            self::assertFalse($providerCalled);
        }
    }

    public function testRejectsInvalidFilterScalars(): void
    {
        $provider = new class implements InterviewListProviderInterface {
            public function search(InterviewSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                return new PaginatedResult([], 0, $page);
            }
        };
        $dataLoader = new class implements InterviewListMetadataDataLoaderInterface {
            public function preload(array $ids): void
            {
            }

            public function resolve(int|string $id): InterviewListMetadata
            {
                return new InterviewListMetadata((string) $id, '', InterviewAccessStatus::INACTIVE);
            }
        };

        $handler = new SearchInterviewsQueryHandler($this->createGuard(), $provider, $dataLoader);
        $lead = $this->makeLeadSubject();

        try {
            $handler(new SearchInterviewsQuery(actor: $lead, profile: 'INVALID'));
            self::fail('Expected InvalidCollaboratorProfileException.');
        } catch (InvalidCollaboratorProfileException) {
            // Expected
        }

        try {
            $handler(new SearchInterviewsQuery(actor: $lead, status: 'INVALID'));
            self::fail('Expected InvalidArgumentException for invalid status.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Invalid interview status', $e->getMessage());
        }

        try {
            $handler(new SearchInterviewsQuery(actor: $lead, accessStatus: 'INVALID'));
            self::fail('Expected InvalidArgumentException for invalid accessStatus.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Invalid interview access status', $e->getMessage());
        }

        $this->expectException(InvalidCollaboratorIdException::class);
        $handler(new SearchInterviewsQuery(actor: $lead, collaboratorId: 'not-a-uuid'));
    }

    private function createGuard(): AuthorizationGuard
    {
        return new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new InterviewLeadPermissionStrategy(),
        ]));
    }

    private function makeLeadSubject(): AuthenticatedSubject
    {
        return new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet(new Permission(InterviewPermissionNode::Interview, Action::Read)),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );
    }
}
