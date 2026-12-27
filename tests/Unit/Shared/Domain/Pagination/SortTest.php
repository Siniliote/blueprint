<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Pagination;

use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use PHPUnit\Framework\TestCase;

final class SortTest extends TestCase
{
    public function testDirectConstructionDefaultsToAscending(): void
    {
        $sort = self::createSort(TestSortField::NAME);

        self::assertSame(TestSortField::NAME, $sort->field);
        self::assertSame(SortDirection::ASC, $sort->direction);
    }

    public function testFromScalarsReturnsNullWhenFieldIsEmpty(): void
    {
        self::assertNull(Sort::fromScalars(TestSortField::class, null));
        self::assertNull(Sort::fromScalars(TestSortField::class, ''));
        self::assertNull(Sort::fromScalars(TestSortField::class, '   '));
    }

    public function testFromScalarsResolvesFieldAndDirection(): void
    {
        $defaultDir = Sort::fromScalars(TestSortField::class, 'name');
        self::assertNotNull($defaultDir);
        self::assertSame(TestSortField::NAME, $defaultDir->field);
        self::assertSame(SortDirection::ASC, $defaultDir->direction);

        $explicitDesc = Sort::fromScalars(TestSortField::class, 'createdAt', 'DESC');
        self::assertNotNull($explicitDesc);
        self::assertSame(TestSortField::CREATED_AT, $explicitDesc->field);
        self::assertSame(SortDirection::DESC, $explicitDesc->direction);

        $trimmedAsc = Sort::fromScalars(TestSortField::class, ' name ', ' asc ');
        self::assertNotNull($trimmedAsc);
        self::assertSame(TestSortField::NAME, $trimmedAsc->field);
        self::assertSame(SortDirection::ASC, $trimmedAsc->direction);
    }

    public function testFromScalarsThrowsOnUnknownField(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Sort::fromScalars(TestSortField::class, 'unknown');
    }

    public function testFromScalarsThrowsOnUnknownDirection(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Sort::fromScalars(TestSortField::class, 'name', 'sideways');
    }

    /**
     * @return Sort<TestSortField>
     */
    private static function createSort(TestSortField $field): Sort
    {
        return new Sort($field);
    }
}
