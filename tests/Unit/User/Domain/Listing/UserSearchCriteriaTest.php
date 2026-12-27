<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\Listing;

use App\User\Domain\Listing\UserSearchCriteria;
use App\User\Domain\Listing\UserSortField;
use PHPUnit\Framework\TestCase;

final class UserSearchCriteriaTest extends TestCase
{
    public function testDefaultsAreAllNull(): void
    {
        $criteria = new UserSearchCriteria();

        self::assertNull($criteria->searchText);
        self::assertNull($criteria->createdFrom);
        self::assertNull($criteria->createdTo);
        self::assertNull($criteria->allowedEmailDomain);
    }

    public function testStoresTypedFiltersAndServerSidePerimeter(): void
    {
        $from = new \DateTimeImmutable('2026-01-01T00:00:00+00:00');
        $to = new \DateTimeImmutable('2026-12-31T23:59:59+00:00');

        $criteria = new UserSearchCriteria(
            searchText: 'alice',
            createdFrom: $from,
            createdTo: $to,
            allowedEmailDomain: 'acme.test',
        );

        self::assertSame('alice', $criteria->searchText);
        self::assertSame($from, $criteria->createdFrom);
        self::assertSame($to, $criteria->createdTo);
        self::assertSame('acme.test', $criteria->allowedEmailDomain);
    }

    public function testSortFieldValuesReturnsAllEnumValues(): void
    {
        self::assertSame(
            ['email', 'firstName', 'lastName', 'createdAt', 'updatedAt'],
            UserSortField::values(),
        );
    }
}
