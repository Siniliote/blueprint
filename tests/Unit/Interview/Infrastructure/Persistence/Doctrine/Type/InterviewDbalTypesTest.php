<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\Persistence\Doctrine\Type;

use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\AccessTokenHashType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\CollaboratorIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\CollaboratorNameType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewAccessEventIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewAccessIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewAccessSessionIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewIdType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewPeriodType;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewQuestionEntryIdType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\TestCase;

final class InterviewDbalTypesTest extends TestCase
{
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->platform = new PostgreSQLPlatform();
    }

    public function testCollaboratorIdTypeConversions(): void
    {
        $type = new CollaboratorIdType();
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01';
        $id = CollaboratorId::fromString($uuid);

        self::assertSame('UUID', $type->getSQLDeclaration([], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($id, $type->convertToPHPValue($id, $this->platform));

        $hydrated = $type->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(CollaboratorId::class, $hydrated);
        self::assertTrue($id->equals($hydrated));

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame($uuid, $type->convertToDatabaseValue($id, $this->platform));
        self::assertSame($uuid, $type->convertToDatabaseValue(strtoupper($uuid), $this->platform));

        try {
            $type->convertToPHPValue('invalid-uuid', $this->platform);
            self::fail('Expected ValueNotConvertible.');
        } catch (ValueNotConvertible) {
            // Expected
        }

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(InterviewId::generate(), $this->platform);
    }

    public function testInterviewIdTypeConversions(): void
    {
        $type = new InterviewIdType();
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02';
        $id = InterviewId::fromString($uuid);

        self::assertSame('UUID', $type->getSQLDeclaration([], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($id, $type->convertToPHPValue($id, $this->platform));

        $hydrated = $type->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(InterviewId::class, $hydrated);
        self::assertTrue($id->equals($hydrated));

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame($uuid, $type->convertToDatabaseValue($id, $this->platform));

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(CollaboratorId::generate(), $this->platform);
    }

    public function testInterviewQuestionEntryIdTypeConversions(): void
    {
        $type = new InterviewQuestionEntryIdType();
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b03';
        $id = InterviewQuestionEntryId::fromString($uuid);

        self::assertSame('UUID', $type->getSQLDeclaration([], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($id, $type->convertToPHPValue($id, $this->platform));

        $hydrated = $type->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(InterviewQuestionEntryId::class, $hydrated);
        self::assertTrue($id->equals($hydrated));

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame($uuid, $type->convertToDatabaseValue($id, $this->platform));

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(InterviewId::generate(), $this->platform);
    }

    public function testCollaboratorNameTypeConversionsAndDefaultLength(): void
    {
        $type = new CollaboratorNameType();
        $name = CollaboratorName::fromString('Alice Martin');

        self::assertSame('VARCHAR(120)', $type->getSQLDeclaration([], $this->platform));
        self::assertSame('VARCHAR(200)', $type->getSQLDeclaration(['length' => 200], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($name, $type->convertToPHPValue($name, $this->platform));

        $hydrated = $type->convertToPHPValue('Alice Martin', $this->platform);
        self::assertInstanceOf(CollaboratorName::class, $hydrated);
        self::assertSame('Alice Martin', $hydrated->toString());

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame('Alice Martin', $type->convertToDatabaseValue($name, $this->platform));

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(InterviewPeriod::fromString('S1 2026'), $this->platform);
    }

    public function testInterviewPeriodTypeConversionsAndDefaultLength(): void
    {
        $type = new InterviewPeriodType();
        $period = InterviewPeriod::fromString('S1 2026');

        self::assertSame('VARCHAR(64)', $type->getSQLDeclaration([], $this->platform));
        self::assertSame('VARCHAR(100)', $type->getSQLDeclaration(['length' => 100], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($period, $type->convertToPHPValue($period, $this->platform));

        $hydrated = $type->convertToPHPValue('S1 2026', $this->platform);
        self::assertInstanceOf(InterviewPeriod::class, $hydrated);
        self::assertSame('S1 2026', $hydrated->toString());

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame('S1 2026', $type->convertToDatabaseValue($period, $this->platform));

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(CollaboratorName::fromString('Alice Martin'), $this->platform);
    }

    public function testInterviewAccessIdAndEventIdAndTokenHashTypesConversions(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b04';

        $accessIdType = new InterviewAccessIdType();
        $accessId = InterviewAccessId::fromString($uuid);
        self::assertSame('UUID', $accessIdType->getSQLDeclaration([], $this->platform));
        self::assertNull($accessIdType->convertToPHPValue(null, $this->platform));
        self::assertSame($accessId, $accessIdType->convertToPHPValue($accessId, $this->platform));
        $hydratedAccessId = $accessIdType->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(InterviewAccessId::class, $hydratedAccessId);
        self::assertTrue($accessId->equals($hydratedAccessId));
        self::assertSame($uuid, $accessIdType->convertToDatabaseValue($accessId, $this->platform));

        $eventIdType = new InterviewAccessEventIdType();
        $eventId = InterviewAccessEventId::fromString($uuid);
        self::assertSame('UUID', $eventIdType->getSQLDeclaration([], $this->platform));
        self::assertNull($eventIdType->convertToPHPValue(null, $this->platform));
        self::assertSame($eventId, $eventIdType->convertToPHPValue($eventId, $this->platform));
        $hydratedEventId = $eventIdType->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(InterviewAccessEventId::class, $hydratedEventId);
        self::assertTrue($eventId->equals($hydratedEventId));
        self::assertSame($uuid, $eventIdType->convertToDatabaseValue($eventId, $this->platform));

        $sessionIdType = new InterviewAccessSessionIdType();
        $sessionId = InterviewAccessSessionId::fromString($uuid);
        self::assertSame('UUID', $sessionIdType->getSQLDeclaration([], $this->platform));
        self::assertNull($sessionIdType->convertToPHPValue(null, $this->platform));
        self::assertSame($sessionId, $sessionIdType->convertToPHPValue($sessionId, $this->platform));
        $hydratedSessionId = $sessionIdType->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(InterviewAccessSessionId::class, $hydratedSessionId);
        self::assertTrue($sessionId->equals($hydratedSessionId));
        self::assertSame($uuid, $sessionIdType->convertToDatabaseValue($sessionId, $this->platform));

        $hashType = new AccessTokenHashType();
        $hex = hash('sha256', 'sample-token');
        $hash = AccessTokenHash::fromString($hex);
        self::assertSame('VARCHAR(64)', $hashType->getSQLDeclaration([], $this->platform));
        self::assertNull($hashType->convertToPHPValue(null, $this->platform));
        self::assertSame($hash, $hashType->convertToPHPValue($hash, $this->platform));
        $hydratedHash = $hashType->convertToPHPValue($hex, $this->platform);
        self::assertInstanceOf(AccessTokenHash::class, $hydratedHash);
        self::assertSame($hex, $hydratedHash->toString());
        self::assertSame($hex, $hashType->convertToDatabaseValue($hash, $this->platform));

        $this->expectException(InvalidType::class);
        $hashType->convertToDatabaseValue(InterviewPeriod::fromString('S1 2026'), $this->platform);
    }
}
