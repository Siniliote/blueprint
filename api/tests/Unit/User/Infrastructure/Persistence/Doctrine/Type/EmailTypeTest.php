<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Persistence\Doctrine\Type;

use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use App\User\Infrastructure\Persistence\Doctrine\Type\EmailType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use PHPUnit\Framework\TestCase;

final class EmailTypeTest extends TestCase
{
    private EmailType $type;
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->type = new EmailType();
        $this->platform = new PostgreSQLPlatform();
    }

    public function testGetSqlDeclarationUsesDefaultLength(): void
    {
        self::assertSame('VARCHAR(180)', $this->type->getSQLDeclaration([], $this->platform));
        self::assertSame('VARCHAR(255)', $this->type->getSQLDeclaration(['length' => 255], $this->platform));
    }

    public function testConvertToPhpValue(): void
    {
        self::assertNull($this->type->convertToPHPValue(null, $this->platform));

        $email = Email::fromString('alice@example.com');
        self::assertSame($email, $this->type->convertToPHPValue($email, $this->platform));

        $hydrated = $this->type->convertToPHPValue('alice@example.com', $this->platform);
        self::assertInstanceOf(Email::class, $hydrated);
        self::assertSame('alice@example.com', $hydrated->toString());
    }

    public function testConvertToPhpValueRejectsNonString(): void
    {
        $this->expectException(InvalidType::class);
        $this->type->convertToPHPValue(123, $this->platform);
    }

    public function testConvertToPhpValueReconstitutesLegacyValueWithoutDomainValidation(): void
    {
        $hydrated = $this->type->convertToPHPValue('legacy-non-rfc-email', $this->platform);
        self::assertInstanceOf(Email::class, $hydrated);
        self::assertSame('legacy-non-rfc-email', $hydrated->toString());
    }

    public function testConvertToDatabaseValue(): void
    {
        self::assertNull($this->type->convertToDatabaseValue(null, $this->platform));
        self::assertSame(
            'alice@example.com',
            $this->type->convertToDatabaseValue(Email::fromString('alice@example.com'), $this->platform),
        );
    }

    public function testConvertToDatabaseValueRejectsIncompatibleValueObject(): void
    {
        $this->expectException(InvalidType::class);
        $this->type->convertToDatabaseValue(UserId::generate(), $this->platform);
    }
}
