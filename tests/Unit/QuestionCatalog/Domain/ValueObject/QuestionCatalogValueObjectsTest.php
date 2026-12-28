<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Domain\ValueObject;

use App\QuestionCatalog\Domain\Exception\InvalidDisplayOrderException;
use App\QuestionCatalog\Domain\Exception\InvalidQuestionIdException;
use App\QuestionCatalog\Domain\Exception\InvalidQuestionLabelException;
use App\QuestionCatalog\Domain\Exception\InvalidTemplateProfileException;
use App\QuestionCatalog\Domain\Exception\InvalidThemeIdException;
use App\QuestionCatalog\Domain\Exception\InvalidThemeNameException;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\QuestionCatalog\Domain\ValueObject\DisplayOrder;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\RoleTemplateSnapshot;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuestionCatalogValueObjectsTest extends TestCase
{
    public function testThemeIdAndQuestionIdGenerationParsingAndErrors(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';

        $themeId = ThemeId::fromString($uuid);
        self::assertSame($uuid, $themeId->toString());
        self::assertTrue($themeId->equals(ThemeId::fromString(strtoupper($uuid))));
        self::assertFalse($themeId->equals(ThemeId::generate()));

        $themeFailure = ThemeId::create('not-a-uuid');
        self::assertTrue($themeFailure->isFailure());
        self::assertInstanceOf(InvalidThemeIdException::class, $themeFailure->error());
        self::assertSame('Invalid question theme ID "not-a-uuid".', $themeFailure->error()->getMessage());

        $questionId = QuestionId::fromString($uuid);
        self::assertSame($uuid, $questionId->toString());
        self::assertTrue($questionId->equals(QuestionId::fromString(strtoupper($uuid))));
        self::assertFalse($questionId->equals(QuestionId::generate()));

        $questionFailure = QuestionId::create('bad-question-id');
        self::assertTrue($questionFailure->isFailure());
        self::assertInstanceOf(InvalidQuestionIdException::class, $questionFailure->error());
        self::assertSame('Invalid question ID "bad-question-id".', $questionFailure->error()->getMessage());
    }

    public function testThemeNameTrimmingNormalizationAndLengthBoundaries(): void
    {
        $name = ThemeName::fromString("\u{00A0}  Architecture\t  Événementielle \n \u{00A0}");
        self::assertSame("Architecture\t  Événementielle", $name->toString());
        self::assertSame('architecture événementielle', $name->normalized());
        self::assertTrue($name->equals(ThemeName::fromString("Architecture\t  Événementielle")));
        self::assertFalse($name->equals(ThemeName::fromString('Other')));

        // Exact max length (120 multibyte characters) is valid
        $maxLengthName = str_repeat('é', ThemeName::MAX_LENGTH);
        self::assertSame($maxLengthName, ThemeName::fromString($maxLengthName)->toString());

        // Unicode case-folding expansion (120 'İ' -> 240 chars after mb_strtolower) fits NORMALIZED_MAX_LENGTH (255)
        $expandingName = ThemeName::fromString(str_repeat('İ', ThemeName::MAX_LENGTH));
        self::assertSame(ThemeName::MAX_LENGTH, mb_strlen($expandingName->toString()));
        self::assertSame(240, mb_strlen($expandingName->normalized()));
        self::assertLessThanOrEqual(ThemeName::NORMALIZED_MAX_LENGTH, mb_strlen($expandingName->normalized()));

        // Empty or Unicode-whitespace-only fails
        $emptyResult = ThemeName::create("\u{00A0}   \u{00A0}");
        self::assertTrue($emptyResult->isFailure());
        self::assertInstanceOf(InvalidThemeNameException::class, $emptyResult->error());
        self::assertSame('Question theme name cannot be empty.', $emptyResult->error()->getMessage());

        // 121 characters fails without echoing raw input
        $tooLong = str_repeat('é', ThemeName::MAX_LENGTH + 1);
        $tooLongResult = ThemeName::create($tooLong);
        self::assertTrue($tooLongResult->isFailure());
        self::assertInstanceOf(InvalidThemeNameException::class, $tooLongResult->error());
        self::assertSame(
            'Question theme name length (121) exceeds maximum length of 120 characters.',
            $tooLongResult->error()->getMessage(),
        );
        self::assertStringNotContainsString($tooLong, $tooLongResult->error()->getMessage());
    }

    public function testQuestionLabelTrimmingAndLengthBoundaries(): void
    {
        $label = QuestionLabel::fromString("\u{00A0}  Explain hexagonal architecture  \u{00A0}");
        self::assertSame('Explain hexagonal architecture', $label->toString());
        self::assertTrue($label->equals(QuestionLabel::fromString('Explain hexagonal architecture')));
        self::assertFalse($label->equals(QuestionLabel::fromString('Different')));

        // Exact max length (500 multibyte characters) is valid
        $maxLengthLabel = str_repeat('à', QuestionLabel::MAX_LENGTH);
        self::assertSame($maxLengthLabel, QuestionLabel::fromString($maxLengthLabel)->toString());

        // Empty or Unicode-whitespace-only fails
        $emptyResult = QuestionLabel::create("\u{00A0}\t\n\u{00A0}");
        self::assertTrue($emptyResult->isFailure());
        self::assertInstanceOf(InvalidQuestionLabelException::class, $emptyResult->error());
        self::assertSame('Question label cannot be empty.', $emptyResult->error()->getMessage());

        // 501 characters fails without echoing raw input
        $tooLong = str_repeat('à', QuestionLabel::MAX_LENGTH + 1);
        $tooLongResult = QuestionLabel::create($tooLong);
        self::assertTrue($tooLongResult->isFailure());
        self::assertInstanceOf(InvalidQuestionLabelException::class, $tooLongResult->error());
        self::assertSame(
            'Question label length (501) exceeds maximum length of 500 characters.',
            $tooLongResult->error()->getMessage(),
        );
        self::assertStringNotContainsString($tooLong, $tooLongResult->error()->getMessage());
    }

    public function testDisplayOrderAcceptsZeroAndPositiveAndRejectsNegative(): void
    {
        $zero = DisplayOrder::fromInt(0);
        $five = DisplayOrder::fromInt(5);

        self::assertSame(0, $zero->toInt());
        self::assertSame(0, $zero->value);
        self::assertTrue($zero->equals(DisplayOrder::create(0)->valueOrThrow()));
        self::assertFalse($zero->equals($five));

        $failure = DisplayOrder::create(-1);
        self::assertTrue($failure->isFailure());
        self::assertSame('Display order must be greater than or equal to 0, got -1.', $failure->error()->getMessage());

        $this->expectException(InvalidDisplayOrderException::class);
        DisplayOrder::fromInt(-10);
    }

    public function testRoleTargetMatchesProfileAndEnumValues(): void
    {
        self::assertSame(['ALL', 'BACK', 'FRONT'], RoleTarget::values());
        self::assertSame(['ACTIVE', 'INACTIVE'], QuestionStatus::values());
        self::assertSame(['VISIBLE', 'HIDDEN'], ThemeStatus::values());
        self::assertSame(['LEAD', 'COLLABORATOR', 'CTO'], ActorRole::values());

        self::assertTrue(RoleTarget::ALL->matchesProfile(TemplateProfile::BACK));
        self::assertTrue(RoleTarget::ALL->matchesProfile(TemplateProfile::FRONT));

        self::assertTrue(RoleTarget::BACK->matchesProfile(TemplateProfile::BACK));
        self::assertFalse(RoleTarget::BACK->matchesProfile(TemplateProfile::FRONT));

        self::assertFalse(RoleTarget::FRONT->matchesProfile(TemplateProfile::BACK));
        self::assertTrue(RoleTarget::FRONT->matchesProfile(TemplateProfile::FRONT));
    }

    public function testTemplateProfileResolvesValidProfilesAndIncludedRoleTargets(): void
    {
        self::assertSame(['BACK', 'FRONT'], TemplateProfile::values());
        self::assertSame(TemplateProfile::BACK, TemplateProfile::fromString('BACK'));
        self::assertSame(TemplateProfile::FRONT, TemplateProfile::fromString('FRONT'));

        self::assertSame([RoleTarget::ALL, RoleTarget::BACK], TemplateProfile::BACK->includedRoleTargets());
        self::assertSame([RoleTarget::ALL, RoleTarget::FRONT], TemplateProfile::FRONT->includedRoleTargets());
    }

    #[DataProvider('provideInvalidTemplateProfiles')]
    public function testTemplateProfileRejectsInvalidValuesFailClosed(string $invalidValue): void
    {
        $result = TemplateProfile::create($invalidValue);

        self::assertTrue($result->isFailure());
        self::assertSame(
            sprintf('Invalid template profile "%s". Expected "BACK" or "FRONT".', $invalidValue),
            $result->error()->getMessage(),
        );

        $this->expectException(InvalidTemplateProfileException::class);
        TemplateProfile::fromString($invalidValue);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidTemplateProfiles(): iterable
    {
        yield 'ALL is not a template profile' => ['ALL'];
        yield 'empty string' => [''];
        yield 'whitespace only' => ['   '];
        yield 'leading and trailing spaces' => [' BACK '];
        yield 'lowercase back' => ['back'];
        yield 'lowercase front' => ['front'];
        yield 'unknown value' => ['FULLSTACK'];
    }

    public function testRoleTemplateSnapshotAndTemplateQuestionSnapshotAreImmutableByValue(): void
    {
        $capturedAt = new \DateTimeImmutable('2026-02-01T09:00:00+00:00');
        $q1 = new TemplateQuestionSnapshot(
            questionId: QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11'),
            themeId: ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            label: 'Explain CQRS',
            roleTarget: RoleTarget::BACK,
            required: true,
            displayOrder: 10,
        );
        $q2 = new TemplateQuestionSnapshot(
            questionId: QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12'),
            themeId: ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            label: 'How do you review PRs?',
            roleTarget: RoleTarget::ALL,
            required: false,
            displayOrder: 20,
        );

        $questions = [$q1, $q2];
        $snapshot = new RoleTemplateSnapshot(TemplateProfile::BACK, $capturedAt, $questions);

        // Mutating the caller array does not affect the snapshot
        $questions[] = $q1;
        unset($questions[0]);

        self::assertSame(TemplateProfile::BACK, $snapshot->profile);
        self::assertSame($capturedAt, $snapshot->capturedAt);
        self::assertSame(2, $snapshot->totalQuestions());
        self::assertSame([$q1, $q2], $snapshot->questions);

        $emptySnapshot = new RoleTemplateSnapshot(TemplateProfile::FRONT, $capturedAt, []);
        self::assertSame(0, $emptySnapshot->totalQuestions());
    }
}
