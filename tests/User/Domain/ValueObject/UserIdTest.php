<?php

declare(strict_types=1);

namespace App\Tests\User\Domain\ValueObject;

use App\User\Domain\Exception\InvalidUserIdException;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;

final class UserIdTest extends TestCase
{
    public function testItAcceptsValidUuid(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';
        $id = UserId::fromString(strtoupper($uuid));

        self::assertSame($uuid, $id->toString());
        self::assertSame($uuid, (string) $id);
        self::assertTrue($id->equals(UserId::fromString($uuid)));
    }

    public function testItRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUserIdException::class);

        UserId::fromString('invalid-uuid');
    }
}
