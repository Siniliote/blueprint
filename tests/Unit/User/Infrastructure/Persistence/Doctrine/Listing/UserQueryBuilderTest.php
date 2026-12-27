<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Persistence\Doctrine\Listing;

use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\User\Domain\Listing\UserSortField;
use App\User\Infrastructure\Persistence\Doctrine\Listing\UserQueryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserQueryBuilderTest extends TestCase
{
    public function testEmptyAndNullFiltersAreNoOps(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $builder
            ->withAllowedEmailDomain(null)
            ->withAllowedEmailDomain('   ')
            ->withAllowedEmailDomain('@')
            ->withSearchText(null)
            ->withSearchText('   ')
            ->createdFrom(null)
            ->createdTo(null)
            ->sortedBy(null);

        self::assertNull($qb->getDQLPart('where'));
        self::assertSame([], $qb->getDQLPart('orderBy'));
        self::assertCount(0, $qb->getParameters());
    }

    public function testFiltersBindParametersAndEscapeLikeWildcards(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $from = new \DateTimeImmutable('2026-01-01T00:00:00+00:00');
        $to = new \DateTimeImmutable('2026-12-31T23:59:59+00:00');

        $builder
            ->withAllowedEmailDomain('  @Acme_100%.test  ')
            ->withSearchText('  50%_off\\deal  ')
            ->createdFrom($from)
            ->createdTo($to);

        $dql = $qb->getDQL();
        self::assertStringContainsString("LOWER(u.email) LIKE :allowedEmailDomain ESCAPE '\\'", $dql);
        self::assertStringContainsString("LOWER(u.email) LIKE :searchText ESCAPE '\\'", $dql);
        self::assertStringContainsString("LOWER(u.firstName) LIKE :searchText ESCAPE '\\'", $dql);
        self::assertStringContainsString("LOWER(u.lastName) LIKE :searchText ESCAPE '\\'", $dql);
        self::assertStringContainsString('u.createdAt >= :createdFrom', $dql);
        self::assertStringContainsString('u.createdAt <= :createdTo', $dql);

        self::assertSame('%@acme\\_100\\%.test', $qb->getParameter('allowedEmailDomain')?->getValue());
        self::assertSame('%50\\%\\_off\\\\deal%', $qb->getParameter('searchText')?->getValue());
        self::assertSame($from, $qb->getParameter('createdFrom')?->getValue());
        self::assertSame($to, $qb->getParameter('createdTo')?->getValue());
    }

    #[DataProvider('provideSortFields')]
    public function testSortedByCoversEveryUserSortFieldWithNullsLast(
        UserSortField $field,
        SortDirection $direction,
        string $expectedDqlColumn,
        string $expectedSqlDirection,
    ): void {
        [$builder, $qb] = $this->createBuilder();

        $builder->sortedBy(new Sort($field, $direction));

        $dql = $qb->getDQL();
        self::assertStringContainsString(
            sprintf('ORDER BY CASE WHEN %s IS NULL THEN 1 ELSE 0 END ASC, %s %s', $expectedDqlColumn, $expectedDqlColumn, $expectedSqlDirection),
            $dql,
        );
    }

    /**
     * @return iterable<string, array{UserSortField, SortDirection, string, string}>
     */
    public static function provideSortFields(): iterable
    {
        yield 'email asc' => [UserSortField::EMAIL, SortDirection::ASC, 'u.email', 'ASC'];
        yield 'email desc' => [UserSortField::EMAIL, SortDirection::DESC, 'u.email', 'DESC'];
        yield 'firstName asc' => [UserSortField::FIRST_NAME, SortDirection::ASC, 'u.firstName', 'ASC'];
        yield 'lastName desc' => [UserSortField::LAST_NAME, SortDirection::DESC, 'u.lastName', 'DESC'];
        yield 'createdAt asc' => [UserSortField::CREATED_AT, SortDirection::ASC, 'u.createdAt', 'ASC'];
        yield 'updatedAt desc' => [UserSortField::UPDATED_AT, SortDirection::DESC, 'u.updatedAt', 'DESC'];
    }

    /**
     * @return array{UserQueryBuilder, QueryBuilder}
     */
    private function createBuilder(): array
    {
        $em = self::createStub(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $em->method('createQueryBuilder')->willReturn($qb);

        return [UserQueryBuilder::create($em), $qb];
    }
}
