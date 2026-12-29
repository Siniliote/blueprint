<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\Shared\Infrastructure\Persistence\Doctrine\FluentQueryBuilder;
use App\Tests\Unit\Shared\Domain\Pagination\TestSortField;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

final class FluentQueryBuilderTest extends TestCase
{
    public function testLikeHelpersEscapeWildcardsAndBackslash(): void
    {
        self::assertSame('%foo%', FluentQueryBuilder::likeContains('foo'));
        self::assertSame('%100\%\_a\\\\b%', FluentQueryBuilder::likeContains('100%_a\\b'));

        self::assertSame('foo%', FluentQueryBuilder::likePrefix('foo'));
        self::assertSame('100\%\_a\\\\b%', FluentQueryBuilder::likePrefix('100%_a\\b'));
    }

    public function testEnsureJoinIsIdempotentAndSupportsLeftAndInner(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $builder
            ->from(\stdClass::class, 'u')
            ->ensureJoin('p', 'u.profile')
            ->ensureJoin('p', 'u.profile')
            ->ensureJoin('r', 'u.role', FluentQueryBuilder::JOIN_INNER)
            ->ensureJoin('r', 'u.role', FluentQueryBuilder::JOIN_LEFT);

        self::assertSame(
            'SELECT u FROM stdClass u LEFT JOIN u.profile p INNER JOIN u.role r',
            $qb->getDQL(),
        );
    }

    public function testEnsureJoinThrowsOnUnsupportedJoinType(): void
    {
        [$builder] = $this->createBuilder();
        $builder->from(\stdClass::class, 'u');

        $this->expectException(\InvalidArgumentException::class);

        $builder->ensureJoin('p', 'u.profile', 'cross');
    }

    public function testWhereIgnoresEmptyFragmentAndBindsParameters(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $now = new \DateTimeImmutable('2026-03-01T12:00:00+00:00');
        $builder
            ->from(\stdClass::class, 'u')
            ->where('')
            ->where('   ', ['unused' => 'value'])
            ->where('u.email = :email', ['email' => 'alice@example.com'])
            ->where('u.expiresAt > :now', ['now' => $now], ['now' => Types::DATETIMETZ_IMMUTABLE]);

        self::assertSame('SELECT u FROM stdClass u WHERE u.email = :email AND u.expiresAt > :now', $qb->getDQL());
        self::assertSame('alice@example.com', $qb->getParameter('email')?->getValue());
        $nowParam = $qb->getParameter('now');
        self::assertNotNull($nowParam);
        self::assertSame($now, $nowParam->getValue());
        self::assertSame(Types::DATETIMETZ_IMMUTABLE, $nowParam->getType());
        self::assertNull($qb->getParameter('unused'));
    }

    public function testApplySortUsesWhitelistNullsLastAndDateDiff(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $whitelist = [
            TestSortField::NAME->value => 'u.name',
            TestSortField::CREATED_AT->value => 'u.createdAt',
        ];

        $builder
            ->from(\stdClass::class, 'u')
            ->applySort(null, $whitelist)
            ->applySort(new Sort(TestSortField::NAME, SortDirection::DESC), $whitelist);

        self::assertSame(
            'SELECT u FROM stdClass u ORDER BY CASE WHEN u.name IS NULL THEN 1 ELSE 0 END ASC, u.name DESC',
            $qb->getDQL(),
        );

        [$dateBuilder, $dateQb] = $this->createBuilder();
        $dateBuilder
            ->from(\stdClass::class, 'u')
            ->applySort(
                new Sort(TestSortField::CREATED_AT, SortDirection::ASC),
                $whitelist,
                [TestSortField::CREATED_AT->value],
            );

        self::assertSame(
            "SELECT u FROM stdClass u ORDER BY CASE WHEN u.createdAt IS NULL THEN 1 ELSE 0 END ASC, DATE_DIFF(u.createdAt, '1970-01-01') ASC",
            $dateQb->getDQL(),
        );
    }

    public function testApplySortThrowsOnFieldNotInWhitelist(): void
    {
        [$builder] = $this->createBuilder();
        $builder->from(\stdClass::class, 'u');

        $this->expectException(\InvalidArgumentException::class);

        $builder->applySort(new Sort(TestSortField::NAME), [TestSortField::CREATED_AT->value => 'u.createdAt']);
    }

    public function testPaginateThrowsWhenFromWasNotCalled(): void
    {
        [$builder] = $this->createBuilder();

        $this->expectException(\LogicException::class);

        $builder->paginate(new Page(1, 10));
    }

    /**
     * @return array{FluentQueryBuilder<\stdClass>, QueryBuilder}
     */
    private function createBuilder(): array
    {
        $em = self::createStub(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $em->method('createQueryBuilder')->willReturn($qb);

        /** @var FluentQueryBuilder<\stdClass> $builder */
        $builder = new FluentQueryBuilder($em);

        return [$builder, $qb];
    }
}
