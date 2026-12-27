<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application\Query;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\SecurityScopes;
use App\User\Application\DTO\UserMetadata;
use App\User\Application\Listing\UserMetadataDataLoaderInterface;
use App\User\Application\Query\SearchUsersQuery;
use App\User\Application\Query\SearchUsersQueryHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Listing\UserListProviderInterface;
use App\User\Domain\Listing\UserSearchCriteria;
use App\User\Domain\Listing\UserSortField;
use App\User\Domain\Security\EmailDomainScope;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;

final class SearchUsersQueryHandlerTest extends TestCase
{
    public function testExecutesStepsInStrictOrderAndBatchPreloadsOnce(): void
    {
        $alice = User::register(
            UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b51'),
            Email::fromString('alice@acme.test'),
            'Alice',
            'Martin',
            new \DateTimeImmutable('2026-02-01T10:00:00+00:00'),
        );
        $bob = User::register(
            UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b52'),
            Email::fromString('bob@acme.test'),
            'Bob',
            'Dupont',
            new \DateTimeImmutable('2026-02-02T10:00:00+00:00'),
        );

        /** @var list<string> $callOrder */
        $callOrder = [];
        $capturedCriteria = null;
        $capturedPage = null;
        $capturedSort = null;

        $provider = new class([$alice, $bob], $callOrder, $capturedCriteria, $capturedPage, $capturedSort) implements UserListProviderInterface {
            /**
             * @param list<User>           $users
             * @param list<string>         $callOrder
             * @param ?Sort<UserSortField> $capturedSort
             */
            public function __construct(
                private readonly array $users,
                private array &$callOrder,
                private ?UserSearchCriteria &$capturedCriteria,
                private ?Page &$capturedPage,
                private ?Sort &$capturedSort,
            ) {
            }

            public function search(UserSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->callOrder[] = 'provider.search';
                $this->capturedCriteria = $criteria;
                $this->capturedPage = $page;
                $this->capturedSort = $sort;

                return new PaginatedResult($this->users, 5, $page);
            }
        };

        $preloadCalls = 0;
        /** @var list<string> $preloadedIds */
        $preloadedIds = [];

        $dataLoader = new class($callOrder, $preloadCalls, $preloadedIds) implements UserMetadataDataLoaderInterface {
            /**
             * @param list<string> $callOrder
             * @param list<string> $preloadedIds
             */
            public function __construct(
                private array &$callOrder,
                private int &$preloadCalls,
                private array &$preloadedIds,
            ) {
            }

            public function preload(array $ids): void
            {
                $this->callOrder[] = 'dataloader.preload';
                ++$this->preloadCalls;
                $this->preloadedIds = $ids;
            }

            public function resolve(int|string $id): UserMetadata
            {
                $this->callOrder[] = 'dataloader.resolve:'.$id;

                return new UserMetadata(emailDomain: 'acme.test');
            }
        };

        $handler = new SearchUsersQueryHandler($provider, $dataLoader);

        $response = $handler(new SearchUsersQuery(
            subject: new AuthenticatedSubject(
                identifier: 'admin@acme.test',
                scopes: new SecurityScopes(new EmailDomainScope('acme.test')),
            ),
            searchText: 'acme',
            createdFrom: '2026-01-01T00:00:00+00:00',
            createdTo: '2026-12-31T23:59:59+00:00',
            page: 2,
            limit: 10,
            sorting: 'email',
            orderBy: 'desc',
        ));

        self::assertSame(
            [
                'provider.search',
                'dataloader.preload',
                'dataloader.resolve:'.$alice->id()->toString(),
                'dataloader.resolve:'.$bob->id()->toString(),
            ],
            $callOrder,
        );
        self::assertSame(1, $preloadCalls);
        self::assertSame([$alice->id()->toString(), $bob->id()->toString()], $preloadedIds);

        self::assertNotNull($capturedCriteria);
        self::assertSame('acme', $capturedCriteria->searchText);
        self::assertSame('acme.test', $capturedCriteria->allowedEmailDomain);
        self::assertSame('2026-01-01T00:00:00+00:00', $capturedCriteria->createdFrom?->format(\DateTimeInterface::ATOM));
        self::assertSame('2026-12-31T23:59:59+00:00', $capturedCriteria->createdTo?->format(\DateTimeInterface::ATOM));

        self::assertNotNull($capturedPage);
        self::assertSame(2, $capturedPage->number);
        self::assertSame(10, $capturedPage->limit);

        self::assertNotNull($capturedSort);
        self::assertSame(UserSortField::EMAIL, $capturedSort->field);
        self::assertSame(SortDirection::DESC, $capturedSort->direction);

        self::assertSame(5, $response->total);
        self::assertCount(2, $response->items);
        self::assertSame('alice@acme.test', $response->items[0]->email);
        self::assertSame('acme.test', $response->items[0]->emailDomain);
        self::assertSame('bob@acme.test', $response->items[1]->email);
    }

    public function testSupportsDateOnlyFilterAndEmptyResultSet(): void
    {
        $capturedCriteria = null;
        $provider = new class($capturedCriteria) implements UserListProviderInterface {
            public function __construct(
                private ?UserSearchCriteria &$capturedCriteria,
            ) {
            }

            public function search(UserSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                $this->capturedCriteria = $criteria;

                return new PaginatedResult([], 0, $page);
            }
        };

        $dataLoader = new class implements UserMetadataDataLoaderInterface {
            /** @var list<string> */
            public array $lastIds = ['sentinel'];

            public function preload(array $ids): void
            {
                $this->lastIds = $ids;
            }

            public function resolve(int|string $id): UserMetadata
            {
                return new UserMetadata(emailDomain: '');
            }
        };

        $handler = new SearchUsersQueryHandler($provider, $dataLoader);
        $response = $handler(new SearchUsersQuery(
            subject: new AuthenticatedSubject('admin@example.com'),
            createdFrom: '2026-03-15',
            createdTo: '   ',
        ));

        self::assertNotNull($capturedCriteria);
        self::assertSame('2026-03-15T00:00:00+00:00', $capturedCriteria->createdFrom?->format(\DateTimeInterface::ATOM));
        self::assertNull($capturedCriteria->createdTo);
        self::assertSame([], $dataLoader->lastIds);
        self::assertSame(0, $response->total);
        self::assertSame([], $response->items);
    }

    public function testRejectsInvalidDateString(): void
    {
        $provider = new class implements UserListProviderInterface {
            public function search(UserSearchCriteria $criteria, Page $page, ?Sort $sort = null): PaginatedResult
            {
                return new PaginatedResult([], 0, $page);
            }
        };
        $dataLoader = new class implements UserMetadataDataLoaderInterface {
            public function preload(array $ids): void
            {
            }

            public function resolve(int|string $id): UserMetadata
            {
                return new UserMetadata(emailDomain: '');
            }
        };

        $handler = new SearchUsersQueryHandler($provider, $dataLoader);

        $this->expectException(\InvalidArgumentException::class);
        $handler(new SearchUsersQuery(
            subject: new AuthenticatedSubject('admin@example.com'),
            createdFrom: 'not-a-date',
        ));
    }
}
