<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Utility;

use App\Shared\Domain\Pagination\SortDirection;
use App\User\Domain\Listing\UserSortField;
use PHPUnit\Framework\TestCase;

final class EnumValuesTraitTest extends TestCase
{
    public function testReturnsBackedValuesInDeclarationOrder(): void
    {
        self::assertSame(['asc', 'desc'], SortDirection::values());
        self::assertSame(['email', 'firstName', 'lastName', 'createdAt', 'updatedAt'], UserSortField::values());
    }
}
