<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type;

use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\QuestionIdType;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\QuestionLabelType;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\ThemeIdType;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\ThemeNameType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use PHPUnit\Framework\TestCase;

final class QuestionCatalogDbalTypesTest extends TestCase
{
    private PostgreSQLPlatform $platform;

    protected function setUp(): void
    {
        $this->platform = new PostgreSQLPlatform();
    }

    public function testThemeIdTypeConversions(): void
    {
        $type = new ThemeIdType();
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01';
        $themeId = ThemeId::fromString($uuid);

        self::assertSame('UUID', $type->getSQLDeclaration([], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($themeId, $type->convertToPHPValue($themeId, $this->platform));

        $hydrated = $type->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(ThemeId::class, $hydrated);
        self::assertTrue($themeId->equals($hydrated));

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame($uuid, $type->convertToDatabaseValue($themeId, $this->platform));
        self::assertSame($uuid, $type->convertToDatabaseValue(strtoupper($uuid), $this->platform));

        try {
            $type->convertToPHPValue('invalid-uuid', $this->platform);
            self::fail('Expected ValueNotConvertible.');
        } catch (ValueNotConvertible) {
            // Expected
        }

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(QuestionId::generate(), $this->platform);
    }

    public function testQuestionIdTypeConversions(): void
    {
        $type = new QuestionIdType();
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02';
        $questionId = QuestionId::fromString($uuid);

        self::assertSame('UUID', $type->getSQLDeclaration([], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($questionId, $type->convertToPHPValue($questionId, $this->platform));

        $hydrated = $type->convertToPHPValue(strtoupper($uuid), $this->platform);
        self::assertInstanceOf(QuestionId::class, $hydrated);
        self::assertTrue($questionId->equals($hydrated));

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame($uuid, $type->convertToDatabaseValue($questionId, $this->platform));

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(ThemeId::generate(), $this->platform);
    }

    public function testThemeNameTypeConversionsAndDefaultLength(): void
    {
        $type = new ThemeNameType();
        $name = ThemeName::fromString('Architecture');

        self::assertSame('VARCHAR(120)', $type->getSQLDeclaration([], $this->platform));
        self::assertSame('VARCHAR(200)', $type->getSQLDeclaration(['length' => 200], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($name, $type->convertToPHPValue($name, $this->platform));

        $hydrated = $type->convertToPHPValue('Architecture', $this->platform);
        self::assertInstanceOf(ThemeName::class, $hydrated);
        self::assertSame('Architecture', $hydrated->toString());

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame('Architecture', $type->convertToDatabaseValue($name, $this->platform));

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(QuestionLabel::fromString('Some label'), $this->platform);
    }

    public function testQuestionLabelTypeConversionsAndDefaultLength(): void
    {
        $type = new QuestionLabelType();
        $label = QuestionLabel::fromString('Explain event sourcing');

        self::assertSame('VARCHAR(500)', $type->getSQLDeclaration([], $this->platform));
        self::assertSame('VARCHAR(600)', $type->getSQLDeclaration(['length' => 600], $this->platform));
        self::assertNull($type->convertToPHPValue(null, $this->platform));
        self::assertSame($label, $type->convertToPHPValue($label, $this->platform));

        $hydrated = $type->convertToPHPValue('Explain event sourcing', $this->platform);
        self::assertInstanceOf(QuestionLabel::class, $hydrated);
        self::assertSame('Explain event sourcing', $hydrated->toString());

        self::assertNull($type->convertToDatabaseValue(null, $this->platform));
        self::assertSame('Explain event sourcing', $type->convertToDatabaseValue($label, $this->platform));

        $this->expectException(InvalidType::class);
        $type->convertToDatabaseValue(ThemeName::fromString('Architecture'), $this->platform);
    }
}
