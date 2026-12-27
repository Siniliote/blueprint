<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Pagination;

use App\Shared\Application\Pagination\PaginatedResponse;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use PHPUnit\Framework\TestCase;

final class PaginatedResponseTest extends TestCase
{
    public function testFromMapsItemsAndPreservesTotal(): void
    {
        $result = new PaginatedResult([1, 2, 3], 42, new Page(1, 3));

        $response = PaginatedResponse::from(
            $result,
            static fn (int $n): string => 'item-'.$n,
        );

        self::assertSame(['item-1', 'item-2', 'item-3'], $response->items);
        self::assertSame(42, $response->total);
    }

    public function testFromHandlesEmptyResult(): void
    {
        /** @var PaginatedResult<int> $result */
        $result = new PaginatedResult([], 0, new Page(1, 20));

        $response = PaginatedResponse::from(
            $result,
            static fn (int $n): string => (string) $n,
        );

        self::assertSame([], $response->items);
        self::assertSame(0, $response->total);
    }
}
