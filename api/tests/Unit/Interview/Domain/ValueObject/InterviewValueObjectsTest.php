<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidCollaboratorIdException;
use App\Interview\Domain\Exception\InvalidCollaboratorNameException;
use App\Interview\Domain\Exception\InvalidCollaboratorProfileException;
use App\Interview\Domain\Exception\InvalidInterviewEntryIdException;
use App\Interview\Domain\Exception\InvalidInterviewIdException;
use App\Interview\Domain\Exception\InvalidInterviewPeriodException;
use App\Interview\Domain\Listing\InterviewSortField;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Interview\Domain\ValueObject\LeadFeedbackVisibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InterviewValueObjectsTest extends TestCase
{
    public function testIdsGenerationParsingEqualityAndErrors(): void
    {
        $uuid = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';

        $collaboratorId = CollaboratorId::fromString($uuid);
        self::assertSame($uuid, $collaboratorId->toString());
        self::assertTrue($collaboratorId->equals(CollaboratorId::fromString(strtoupper($uuid))));
        self::assertFalse($collaboratorId->equals(CollaboratorId::generate()));

        $collaboratorFailure = CollaboratorId::create('not-a-uuid');
        self::assertTrue($collaboratorFailure->isFailure());
        self::assertInstanceOf(InvalidCollaboratorIdException::class, $collaboratorFailure->error());
        self::assertSame('Invalid collaborator ID "not-a-uuid".', $collaboratorFailure->error()->getMessage());

        $interviewId = InterviewId::fromString($uuid);
        self::assertSame($uuid, $interviewId->toString());
        self::assertTrue($interviewId->equals(InterviewId::fromString(strtoupper($uuid))));
        self::assertFalse($interviewId->equals(InterviewId::generate()));

        $interviewFailure = InterviewId::create('invalid-interview-id');
        self::assertTrue($interviewFailure->isFailure());
        self::assertInstanceOf(InvalidInterviewIdException::class, $interviewFailure->error());
        self::assertSame('Invalid interview ID "invalid-interview-id".', $interviewFailure->error()->getMessage());

        $entryId = InterviewQuestionEntryId::fromString($uuid);
        self::assertSame($uuid, $entryId->toString());
        self::assertTrue($entryId->equals(InterviewQuestionEntryId::fromString(strtoupper($uuid))));
        self::assertFalse($entryId->equals(InterviewQuestionEntryId::generate()));

        $entryFailure = InterviewQuestionEntryId::create('bad-entry-id');
        self::assertTrue($entryFailure->isFailure());
        self::assertInstanceOf(InvalidInterviewEntryIdException::class, $entryFailure->error());
        self::assertSame('Invalid interview question entry ID "bad-entry-id".', $entryFailure->error()->getMessage());
    }

    public function testCollaboratorNameUnicodeTrimmingNormalizationAndLengthBoundaries(): void
    {
        $name = CollaboratorName::fromString("\u{00A0}  Élodie\t  Martin-Dupont \n \u{00A0}");
        self::assertSame("Élodie\t  Martin-Dupont", $name->toString());
        self::assertSame('élodie martin-dupont', $name->normalized());
        self::assertTrue($name->equals(CollaboratorName::fromString("Élodie\t  Martin-Dupont")));
        self::assertFalse($name->equals(CollaboratorName::fromString('Alice Martin')));

        // Exact max length (120 multibyte characters) is valid
        $maxLengthName = str_repeat('é', CollaboratorName::MAX_LENGTH);
        self::assertSame($maxLengthName, CollaboratorName::fromString($maxLengthName)->toString());

        // Unicode case-folding expansion (120 'İ' -> 240 chars after mb_strtolower) fits NORMALIZED_MAX_LENGTH (255)
        $expandingName = CollaboratorName::fromString(str_repeat('İ', CollaboratorName::MAX_LENGTH));
        self::assertSame(CollaboratorName::MAX_LENGTH, mb_strlen($expandingName->toString()));
        self::assertSame(240, mb_strlen($expandingName->normalized()));
        self::assertLessThanOrEqual(CollaboratorName::NORMALIZED_MAX_LENGTH, mb_strlen($expandingName->normalized()));

        // Empty or Unicode-whitespace-only fails
        $emptyResult = CollaboratorName::create('');
        self::assertTrue($emptyResult->isFailure());
        self::assertInstanceOf(InvalidCollaboratorNameException::class, $emptyResult->error());
        self::assertSame('Collaborator name cannot be empty.', $emptyResult->error()->getMessage());

        $whitespaceResult = CollaboratorName::create("\u{00A0} \t\n \u{00A0}");
        self::assertTrue($whitespaceResult->isFailure());
        self::assertInstanceOf(InvalidCollaboratorNameException::class, $whitespaceResult->error());
        self::assertSame('Collaborator name cannot be empty.', $whitespaceResult->error()->getMessage());

        // 121 characters fails without echoing raw input
        $tooLong = str_repeat('é', CollaboratorName::MAX_LENGTH + 1);
        $tooLongResult = CollaboratorName::create($tooLong);
        self::assertTrue($tooLongResult->isFailure());
        self::assertInstanceOf(InvalidCollaboratorNameException::class, $tooLongResult->error());
        self::assertSame(
            'Collaborator name length (121) exceeds maximum length of 120 characters.',
            $tooLongResult->error()->getMessage(),
        );
        self::assertStringNotContainsString($tooLong, $tooLongResult->error()->getMessage());
    }

    public function testInterviewPeriodUnicodeTrimmingNormalizationAndLengthBoundaries(): void
    {
        $period = InterviewPeriod::fromString("\u{00A0}  Été\t  2026 \n \u{00A0}");
        self::assertSame("Été\t  2026", $period->toString());
        self::assertSame('été 2026', $period->normalized());
        self::assertTrue($period->equals(InterviewPeriod::fromString("Été\t  2026")));
        self::assertFalse($period->equals(InterviewPeriod::fromString('S2 2026')));

        // Exact max length (64 multibyte characters) is valid
        $maxLengthPeriod = str_repeat('à', InterviewPeriod::MAX_LENGTH);
        self::assertSame($maxLengthPeriod, InterviewPeriod::fromString($maxLengthPeriod)->toString());

        // Unicode case-folding expansion (64 'İ' -> 128 chars after mb_strtolower) fits NORMALIZED_MAX_LENGTH (128)
        $expandingPeriod = InterviewPeriod::fromString(str_repeat('İ', InterviewPeriod::MAX_LENGTH));
        self::assertSame(InterviewPeriod::MAX_LENGTH, mb_strlen($expandingPeriod->toString()));
        self::assertSame(128, mb_strlen($expandingPeriod->normalized()));
        self::assertLessThanOrEqual(InterviewPeriod::NORMALIZED_MAX_LENGTH, mb_strlen($expandingPeriod->normalized()));

        // Empty or Unicode-whitespace-only fails
        $emptyResult = InterviewPeriod::create('');
        self::assertTrue($emptyResult->isFailure());
        self::assertInstanceOf(InvalidInterviewPeriodException::class, $emptyResult->error());
        self::assertSame('Interview period cannot be empty.', $emptyResult->error()->getMessage());

        $whitespaceResult = InterviewPeriod::create("\u{00A0}   \t\u{00A0}");
        self::assertTrue($whitespaceResult->isFailure());
        self::assertInstanceOf(InvalidInterviewPeriodException::class, $whitespaceResult->error());
        self::assertSame('Interview period cannot be empty.', $whitespaceResult->error()->getMessage());

        // 65 characters fails without echoing raw input
        $tooLong = str_repeat('à', InterviewPeriod::MAX_LENGTH + 1);
        $tooLongResult = InterviewPeriod::create($tooLong);
        self::assertTrue($tooLongResult->isFailure());
        self::assertInstanceOf(InvalidInterviewPeriodException::class, $tooLongResult->error());
        self::assertSame(
            'Interview period length (65) exceeds maximum length of 64 characters.',
            $tooLongResult->error()->getMessage(),
        );
        self::assertStringNotContainsString($tooLong, $tooLongResult->error()->getMessage());
    }

    public function testCollaboratorProfileResolvesValidValues(): void
    {
        self::assertSame(['BACK', 'FRONT'], CollaboratorProfile::values());
        self::assertSame(CollaboratorProfile::BACK, CollaboratorProfile::fromString('BACK'));
        self::assertSame(CollaboratorProfile::FRONT, CollaboratorProfile::fromString('FRONT'));
        self::assertSame(CollaboratorProfile::BACK, CollaboratorProfile::create('BACK')->valueOrThrow());
        self::assertSame(CollaboratorProfile::FRONT, CollaboratorProfile::create('FRONT')->valueOrThrow());
    }

    #[DataProvider('provideInvalidCollaboratorProfiles')]
    public function testCollaboratorProfileRejectsInvalidValuesFailClosed(string $invalidValue): void
    {
        $result = CollaboratorProfile::create($invalidValue);

        self::assertTrue($result->isFailure());
        self::assertSame(
            sprintf('Invalid collaborator profile "%s". Expected "BACK" or "FRONT".', $invalidValue),
            $result->error()->getMessage(),
        );

        $this->expectException(InvalidCollaboratorProfileException::class);
        CollaboratorProfile::fromString($invalidValue);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidCollaboratorProfiles(): iterable
    {
        yield 'ALL is not a collaborator profile' => ['ALL'];
        yield 'empty string' => [''];
        yield 'whitespace only' => ['   '];
        yield 'padded BACK' => [' BACK '];
        yield 'padded FRONT' => [' FRONT '];
        yield 'lowercase back' => ['back'];
        yield 'lowercase front' => ['front'];
        yield 'unknown FULLSTACK' => ['FULLSTACK'];
    }

    public function testEnumsAndFrozenQuestionDataExposeExpectedValues(): void
    {
        self::assertSame(['PREPARATION', 'IN_PROGRESS', 'CLOSED'], InterviewStatus::values());
        self::assertSame(['INACTIVE', 'ACTIVE', 'REVOKED', 'EXPIRED'], InterviewAccessStatus::values());
        self::assertSame(['NONE', 'DRAFT', 'SHARED'], LeadFeedbackVisibility::values());
        self::assertSame(
            ['createdAt', 'updatedAt', 'period', 'status', 'lastAccessedAt'],
            InterviewSortField::values(),
        );

        $frozen = new FrozenQuestionData(
            sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11',
            sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01',
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            questionLabel: 'Explain CQRS',
            roleTarget: 'BACK',
            required: true,
            displayOrder: 10,
        );

        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11', $frozen->sourceQuestionId);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01', $frozen->sourceThemeId);
        self::assertSame('Architecture', $frozen->themeName);
        self::assertSame(1, $frozen->themeDisplayOrder);
        self::assertSame('Explain CQRS', $frozen->questionLabel);
        self::assertSame('BACK', $frozen->roleTarget);
        self::assertTrue($frozen->required);
        self::assertSame(10, $frozen->displayOrder);
    }
}
