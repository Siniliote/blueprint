<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Pagination;

use App\Shared\Domain\Pagination\Page;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testDefaults(): void
    {
        $page = new Page();

        self::assertSame(1, $page->number);
        self::assertSame(Page::DEFAULT_LIMIT, $page->limit);
        self::assertSame(0, $page->offset());
    }

    public function testClampsNumberAndLimitToBounds(): void
    {
        $belowMin = new Page(number: 0, limit: 0);
        self::assertSame(1, $belowMin->number);
        self::assertSame(Page::MIN_LIMIT, $belowMin->limit);

        $negative = new Page(number: -5, limit: -10);
        self::assertSame(1, $negative->number);
        self::assertSame(Page::MIN_LIMIT, $negative->limit);

        $aboveMax = new Page(number: 2, limit: Page::MAX_LIMIT + 50);
        self::assertSame(2, $aboveMax->number);
        self::assertSame(Page::MAX_LIMIT, $aboveMax->limit);
    }

    public function testOffsetCalculation(): void
    {
        self::assertSame(0, (new Page(1, 20))->offset());
        self::assertSame(1, (new Page(2, 1))->offset());
        self::assertSame(20, (new Page(3, 10))->offset());
    }
}
