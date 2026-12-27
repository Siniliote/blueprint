<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Pagination;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use PHPUnit\Framework\TestCase;

final class PaginatedResultTest extends TestCase
{
    public function testHoldsItemsTotalAndPage(): void
    {
        $page = new Page(2, 10);
        $result = new PaginatedResult(['a', 'b'], 25, $page);

        self::assertSame(['a', 'b'], $result->items);
        self::assertSame(25, $result->total);
        self::assertSame($page, $result->page);
    }
}
