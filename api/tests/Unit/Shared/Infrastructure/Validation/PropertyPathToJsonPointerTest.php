<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Validation;

use App\Shared\Infrastructure\Validation\PropertyPathToJsonPointer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PropertyPathToJsonPointerTest extends TestCase
{
    #[DataProvider('providePaths')]
    public function testItConvertsPropertyPathToJsonPointer(string $propertyPath, string $expectedPointer): void
    {
        $converter = new PropertyPathToJsonPointer();

        self::assertSame($expectedPointer, $converter->convert($propertyPath));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providePaths(): iterable
    {
        yield 'empty path' => ['', ''];
        yield 'simple field' => ['email', '/email'];
        yield 'nested object' => ['address.city', '/address/city'];
        yield 'indexed array item' => ['lines[0].quantity', '/lines/0/quantity'];
        yield 'root array item' => ['[0].name', '/0/name'];
        yield 'deep nested arrays' => ['orders[2].items[1].sku', '/orders/2/items/1/sku'];
        yield 'rfc6901 escaping' => ['a/b.c~d', '/a~1b/c~0d'];
    }
}
