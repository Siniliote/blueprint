<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Infrastructure\QuestionTemplate;

use App\QuestionCatalog\Application\Query\TemplatePreviewFinderInterface;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Infrastructure\QuestionTemplate\DbalActiveQuestionTemplateProvider;
use App\Shared\Application\QuestionTemplate\ActiveTemplateProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class DbalActiveQuestionTemplateProviderTest extends TestCase
{
    #[DataProvider('provideProfileMappings')]
    public function testCapturesFrozenRoleTemplateDelegatingToPreviewFinderAndNormalizingCapturedAtToUtc(
        ActiveTemplateProfile $activeProfile,
        TemplateProfile $expectedTemplateProfile,
        RoleTarget $roleTarget,
    ): void {
        $clock = new MockClock('2026-03-01T14:30:00+02:00');
        $capturedProfile = null;
        $snapshots = [
            new TemplateQuestionSnapshot(
                questionId: QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11'),
                themeId: ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
                themeName: 'Architecture',
                themeDisplayOrder: 1,
                label: 'Explain hexagonal architecture',
                roleTarget: $roleTarget,
                required: true,
                displayOrder: 5,
            ),
            new TemplateQuestionSnapshot(
                questionId: QuestionId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12'),
                themeId: ThemeId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02'),
                themeName: 'Quality',
                themeDisplayOrder: 2,
                label: 'Describe your testing strategy',
                roleTarget: RoleTarget::ALL,
                required: false,
                displayOrder: 1,
            ),
        ];

        $finder = new class($snapshots, $capturedProfile) implements TemplatePreviewFinderInterface {
            /**
             * @param list<TemplateQuestionSnapshot> $snapshots
             */
            public function __construct(
                private readonly array $snapshots,
                private ?TemplateProfile &$capturedProfile,
            ) {
            }

            public function findActiveQuestionsForProfile(TemplateProfile $profile): array
            {
                $this->capturedProfile = $profile;

                return $this->snapshots;
            }
        };

        $provider = new DbalActiveQuestionTemplateProvider($finder, $clock);
        $frozen = $provider->captureForProfile($activeProfile);

        self::assertSame($expectedTemplateProfile, $capturedProfile);
        self::assertSame($activeProfile, $frozen->profile);
        self::assertSame('UTC', $frozen->capturedAt->getTimezone()->getName());
        self::assertSame('2026-03-01T12:30:00+00:00', $frozen->capturedAt->format(\DateTimeInterface::ATOM));
        self::assertSame(2, $frozen->totalQuestions());
        self::assertCount(2, $frozen->questions);

        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11', $frozen->questions[0]->questionId);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01', $frozen->questions[0]->themeId);
        self::assertSame('Architecture', $frozen->questions[0]->themeName);
        self::assertSame(1, $frozen->questions[0]->themeDisplayOrder);
        self::assertSame('Explain hexagonal architecture', $frozen->questions[0]->label);
        self::assertSame($roleTarget->value, $frozen->questions[0]->roleTarget);
        self::assertTrue($frozen->questions[0]->required);
        self::assertSame(5, $frozen->questions[0]->displayOrder);

        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12', $frozen->questions[1]->questionId);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02', $frozen->questions[1]->themeId);
        self::assertSame('Quality', $frozen->questions[1]->themeName);
        self::assertSame(2, $frozen->questions[1]->themeDisplayOrder);
        self::assertSame('Describe your testing strategy', $frozen->questions[1]->label);
        self::assertSame('ALL', $frozen->questions[1]->roleTarget);
        self::assertFalse($frozen->questions[1]->required);
        self::assertSame(1, $frozen->questions[1]->displayOrder);
    }

    /**
     * @return iterable<string, array{ActiveTemplateProfile, TemplateProfile, RoleTarget}>
     */
    public static function provideProfileMappings(): iterable
    {
        yield 'BACK profile' => [ActiveTemplateProfile::BACK, TemplateProfile::BACK, RoleTarget::BACK];
        yield 'FRONT profile' => [ActiveTemplateProfile::FRONT, TemplateProfile::FRONT, RoleTarget::FRONT];
    }

    public function testCapturesEmptyFrozenRoleTemplateWhenNoActiveQuestionsMatch(): void
    {
        $clock = new MockClock('2026-03-01T10:00:00+00:00');
        $finder = new class implements TemplatePreviewFinderInterface {
            public function findActiveQuestionsForProfile(TemplateProfile $profile): array
            {
                return [];
            }
        };

        $provider = new DbalActiveQuestionTemplateProvider($finder, $clock);
        $frozen = $provider->captureForProfile(ActiveTemplateProfile::BACK);

        self::assertSame(ActiveTemplateProfile::BACK, $frozen->profile);
        self::assertSame(0, $frozen->totalQuestions());
        self::assertSame([], $frozen->questions);
    }
}
