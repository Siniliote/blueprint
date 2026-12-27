<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\ValueObject;

use App\User\Domain\Exception\InvalidUserIdException;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class UserIdTest extends TestCase
{
    public function testItAcceptsValidUuid(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';
        $id = UserId::fromString(strtoupper($uuid));

        self::assertSame($uuid, $id->toString());
        self::assertSame($uuid, (string) $id);
        self::assertTrue($id->toUuid()->equals(Uuid::fromString($uuid)));
        self::assertTrue($id->equals(UserId::fromUuid(Uuid::fromString($uuid))));
    }

    public function testItGeneratesValidUuid(): void
    {
        $id = UserId::generate();

        self::assertTrue(Uuid::isValid($id->toString()));
    }

    public function testItRejectsInvalidUuid(): void
    {
        $this->expectException(InvalidUserIdException::class);

        UserId::fromString('invalid-uuid');
    }
}
