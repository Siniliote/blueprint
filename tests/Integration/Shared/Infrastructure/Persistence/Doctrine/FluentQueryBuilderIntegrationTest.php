<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\Shared\Infrastructure\Persistence\Doctrine\FluentQueryBuilder;
use App\Tests\Unit\Shared\Domain\Pagination\TestSortField;
use App\User\Domain\Entity\User;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FluentQueryBuilderIntegrationTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testPaginateClonesBuilderAndAppliesTieBreakerAndLikeEscaping(): void
    {
        $u1 = User::register(
            UserId::fromString('0195a000-0000-7000-8000-000000000001'),
            Email::fromString('alpha@example.com'),
            'Same',
            '100%_User',
            new \DateTimeImmutable('2026-01-10T08:00:00+00:00'),
        );
        $u2 = User::register(
            UserId::fromString('0195a000-0000-7000-8000-000000000002'),
            Email::fromString('beta@example.com'),
            'Same',
            '100X_User',
            new \DateTimeImmutable('2026-01-10T18:00:00+00:00'),
        );
        $u3 = User::register(
            UserId::fromString('0195a000-0000-7000-8000-000000000003'),
            Email::fromString('gamma@example.com'),
            'Zeta',
            'Other',
            new \DateTimeImmutable('2026-01-11T09:00:00+00:00'),
        );

        $this->entityManager->persist($u1);
        $this->entityManager->persist($u2);
        $this->entityManager->persist($u3);
        $this->entityManager->flush();

        // 1. Pagination + tie-breaker + clone safety (calling paginate twice on same builder)
        /** @var FluentQueryBuilder<User> $builder */
        $builder = new FluentQueryBuilder($this->entityManager);
        $builder
            ->from(User::class, 'u')
            ->where('u.email IN (:emails)', ['emails' => ['alpha@example.com', 'beta@example.com', 'gamma@example.com']])
            ->applySort(
                new Sort(TestSortField::NAME, SortDirection::ASC),
                [TestSortField::NAME->value => 'u.firstName'],
            );

        $page1 = $builder->paginate(new Page(1, 1));
        $page2 = $builder->paginate(new Page(2, 1));

        self::assertSame(3, $page1->total);
        self::assertCount(1, $page1->items);
        self::assertSame('0195a000-0000-7000-8000-000000000001', $page1->items[0]->id()->toString());

        self::assertSame(3, $page2->total);
        self::assertCount(1, $page2->items);
        self::assertSame('0195a000-0000-7000-8000-000000000002', $page2->items[0]->id()->toString());

        // 2. Date-day sort (u1 and u2 are on 2026-01-10, u3 on 2026-01-11; DESC puts u3 first, then u1 before u2 via id ASC tie-breaker)
        /** @var FluentQueryBuilder<User> $dateBuilder */
        $dateBuilder = new FluentQueryBuilder($this->entityManager);
        $dateResult = $dateBuilder
            ->from(User::class, 'u')
            ->where('u.email IN (:emails)', ['emails' => ['alpha@example.com', 'beta@example.com', 'gamma@example.com']])
            ->applySort(
                new Sort(TestSortField::CREATED_AT, SortDirection::DESC),
                [TestSortField::CREATED_AT->value => 'u.createdAt'],
                [TestSortField::CREATED_AT->value],
            )
            ->paginate(new Page(1, 10));

        self::assertSame(3, $dateResult->total);
        self::assertSame(
            [
                '0195a000-0000-7000-8000-000000000003',
                '0195a000-0000-7000-8000-000000000001',
                '0195a000-0000-7000-8000-000000000002',
            ],
            array_map(static fn (User $u): string => $u->id()->toString(), $dateResult->items),
        );

        // 3. LIKE escaping: '100%_' matches only '100%_User', not '100X_User'
        /** @var FluentQueryBuilder<User> $likeBuilder */
        $likeBuilder = new FluentQueryBuilder($this->entityManager);
        $likeResult = $likeBuilder
            ->from(User::class, 'u')
            ->where('u.lastName LIKE :pattern', ['pattern' => FluentQueryBuilder::likePrefix('100%_')])
            ->paginate(new Page(1, 10));

        self::assertSame(1, $likeResult->total);
        self::assertCount(1, $likeResult->items);
        self::assertSame('0195a000-0000-7000-8000-000000000001', $likeResult->items[0]->id()->toString());
    }
}
