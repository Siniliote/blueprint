<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Infrastructure\Persistence\Doctrine\Listing;

use App\QuestionCatalog\Domain\Listing\QuestionSortField;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Listing\QuestionQueryBuilder;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuestionQueryBuilderTest extends TestCase
{
    public function testWithLeadAccessFalseForcesAlwaysFalsePredicate(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $builder->withLeadAccess(false);

        self::assertStringContainsString('WHERE 1 = 0', $qb->getDQL());
    }

    public function testWithLeadAccessTrueAndNullFiltersAreNoOps(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $builder
            ->withLeadAccess(true)
            ->withSearchText(null)
            ->withSearchText('   ')
            ->withSearchText("\u{00A0}\u{00A0}")
            ->withRoleTarget(null)
            ->withThemeId(null)
            ->withStatus(null)
            ->withRequired(null);

        self::assertNull($qb->getDQLPart('where'));
        self::assertSame([], $qb->getDQLPart('join'));
        self::assertCount(0, $qb->getParameters());
    }

    public function testFiltersBindParametersAndEscapeLikeWildcards(): void
    {
        [$builder, $qb] = $this->createBuilder();
        $themeId = ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01');

        $builder
            ->withLeadAccess(true)
            ->withSearchText("\u{00A0} 50%_off\\Événement \u{00A0}")
            ->withRoleTarget(RoleTarget::BACK)
            ->withThemeId($themeId)
            ->withStatus(QuestionStatus::ACTIVE)
            ->withRequired(true);

        $dql = $qb->getDQL();
        self::assertStringNotContainsString('1 = 0', $dql);
        self::assertStringContainsString('INNER JOIN q.theme t', $dql);
        self::assertStringContainsString("LOWER(q.label) LIKE LOWER(:searchText) ESCAPE '\\'", $dql);
        self::assertStringContainsString("LOWER(t.name) LIKE LOWER(:searchText) ESCAPE '\\'", $dql);
        self::assertStringContainsString('q.roleTarget = :roleTarget', $dql);
        self::assertStringContainsString('IDENTITY(q.theme) = :themeId', $dql);
        self::assertStringContainsString('q.status = :status', $dql);
        self::assertStringContainsString('q.required = :required', $dql);

        self::assertSame('%50\\%\\_off\\\\événement%', $qb->getParameter('searchText')?->getValue());
        self::assertSame('BACK', $qb->getParameter('roleTarget')?->getValue());
        self::assertSame($themeId->toString(), $qb->getParameter('themeId')?->getValue());
        self::assertSame('ACTIVE', $qb->getParameter('status')?->getValue());
        self::assertTrue($qb->getParameter('required')?->getValue());
    }

    public function testWithRequiredFalseBindsBooleanFalse(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $builder->withRequired(false);

        self::assertStringContainsString('q.required = :required', $qb->getDQL());
        self::assertFalse($qb->getParameter('required')?->getValue());
    }

    public function testSortedByNullFallsBackToDisplayOrderAsc(): void
    {
        [$builder, $qb] = $this->createBuilder();

        $builder->sortedBy(null);

        self::assertStringContainsString(
            'ORDER BY CASE WHEN q.displayOrder IS NULL THEN 1 ELSE 0 END ASC, q.displayOrder ASC',
            $qb->getDQL(),
        );
    }

    #[DataProvider('provideSortFields')]
    public function testSortedByCoversEveryQuestionSortField(
        QuestionSortField $field,
        SortDirection $direction,
        string $expectedDqlColumn,
        string $expectedSqlDirection,
    ): void {
        [$builder, $qb] = $this->createBuilder();

        $builder->sortedBy(new Sort($field, $direction));

        self::assertStringContainsString(
            sprintf(
                'ORDER BY CASE WHEN %s IS NULL THEN 1 ELSE 0 END ASC, %s %s',
                $expectedDqlColumn,
                $expectedDqlColumn,
                $expectedSqlDirection,
            ),
            $qb->getDQL(),
        );
    }

    /**
     * @return iterable<string, array{QuestionSortField, SortDirection, string, string}>
     */
    public static function provideSortFields(): iterable
    {
        yield 'displayOrder asc' => [QuestionSortField::DISPLAY_ORDER, SortDirection::ASC, 'q.displayOrder', 'ASC'];
        yield 'displayOrder desc' => [QuestionSortField::DISPLAY_ORDER, SortDirection::DESC, 'q.displayOrder', 'DESC'];
        yield 'createdAt asc' => [QuestionSortField::CREATED_AT, SortDirection::ASC, 'q.createdAt', 'ASC'];
        yield 'updatedAt desc' => [QuestionSortField::UPDATED_AT, SortDirection::DESC, 'q.updatedAt', 'DESC'];
        yield 'label asc' => [QuestionSortField::LABEL, SortDirection::ASC, 'q.label', 'ASC'];
        yield 'roleTarget desc' => [QuestionSortField::ROLE_TARGET, SortDirection::DESC, 'q.roleTarget', 'DESC'];
        yield 'status asc' => [QuestionSortField::STATUS, SortDirection::ASC, 'q.status', 'ASC'];
    }

    /**
     * @return array{QuestionQueryBuilder, QueryBuilder}
     */
    private function createBuilder(): array
    {
        $em = self::createStub(EntityManagerInterface::class);
        $qb = new QueryBuilder($em);
        $em->method('createQueryBuilder')->willReturn($qb);

        return [QuestionQueryBuilder::create($em), $qb];
    }
}
