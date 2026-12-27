<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Persistence\Doctrine\Type;

use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use App\User\Infrastructure\Persistence\Doctrine\Type\UserIdType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\TestCase;

final class UserIdTypeTest extends TestCase
{
    private UserIdType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new UserIdType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testGetSqlDeclarationUsesNativePostgresUuid(): void
    {
        self::assertSame('UUID', $this->type->getSQLDeclaration([], $this->platform));
    }

    public function testConvertToPhpValue(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';

        self::assertNull($this->type->convertToPHPValue(null, $this->platform));

        $id = UserId::fromString($uuid);
        self::assertSame($id, $this->type->convertToPHPValue($id, $this->platform));

        $hydrated = $this->type->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(UserId::class, $hydrated);
        self::assertTrue($id->equals($hydrated));
    }

    public function testConvertToPhpValueRejectsNonString(): void
    {
        $this->expectException(InvalidType::class);
        $this->type->convertToPHPValue(42, $this->platform);
    }

    public function testConvertToPhpValueRejectsInvalidUuid(): void
    {
        $this->expectException(ValueNotConvertible::class);
        $this->type->convertToPHPValue('invalid-uuid', $this->platform);
    }

    public function testConvertToDatabaseValue(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';

        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
        self::assertSame($uuid, $this->type->convertToDatabaseValue(UserId::fromString($uuid), $this->platform));
        self::assertSame($uuid, $this->type->convertToDatabaseValue(strtoupper($uuid), $this->platform));
    }

    public function testConvertToDatabaseValueRejectsInvalidString(): void
    {
        $this->expectException(ValueNotConvertible::class);
        $this->type->convertToDatabaseValue('not-a-uuid', $this->platform);
    }

    public function testConvertToDatabaseValueRejectsIncompatibleValueObject(): void
    {
        $this->expectException(InvalidType::class);
        $this->type->convertToDatabaseValue(Email::fromString('alice@example.com'), $this->platform);
    }
}
