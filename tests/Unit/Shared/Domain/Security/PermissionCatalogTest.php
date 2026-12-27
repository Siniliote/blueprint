<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security;

use App\Shared\Domain\Security\PermissionCatalog;
use App\Tests\Unit\Shared\Domain\Security\Fixture\BlankPermissionNodeProvider;
use App\Tests\Unit\Shared\Domain\Security\Fixture\ConflictingPermissionNodeProvider;
use App\Tests\Unit\Shared\Domain\Security\Fixture\ExtraPermissionNode;
use App\Tests\Unit\Shared\Domain\Security\Fixture\ExtraPermissionNodeProvider;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNodeProvider;
use PHPUnit\Framework\TestCase;

final class PermissionCatalogTest extends TestCase
{
    public function testEmptyCatalogReturnsNullAndEmptyList(): void
    {
        $catalog = new PermissionCatalog();

        self::assertSame([], $catalog->all());
        self::assertNull($catalog->findNode('order'));
    }

    public function testItAggregatesNodesAcrossMultipleProviders(): void
    {
        $catalog = new PermissionCatalog([
            new TestPermissionNodeProvider(),
            new ExtraPermissionNodeProvider(),
        ]);

        self::assertSame(TestPermissionNode::Order, $catalog->findNode('order'));
        self::assertSame(TestPermissionNode::Invoice, $catalog->findNode('invoice'));
        self::assertSame(ExtraPermissionNode::Report, $catalog->findNode('report'));
        self::assertNull($catalog->findNode('unknown'));
        self::assertSame([
            TestPermissionNode::Order,
            TestPermissionNode::Invoice,
            ExtraPermissionNode::Report,
        ], $catalog->all());
    }

    public function testItAllowsSameEnumCaseRegisteredTwiceWithoutDuplicating(): void
    {
        $catalog = new PermissionCatalog([
            new TestPermissionNodeProvider(),
            new TestPermissionNodeProvider(),
        ]);

        self::assertCount(2, $catalog->all());
    }

    public function testItRejectsBlankNodeValue(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot have an empty value.');

        new PermissionCatalog([
            new BlankPermissionNodeProvider(),
        ]);
    }

    public function testItRejectsNodeValueCollisionBetweenTwoProviders(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Duplicate permission node value "order"');

        new PermissionCatalog([
            new TestPermissionNodeProvider(),
            new ConflictingPermissionNodeProvider(),
        ]);
    }
}
