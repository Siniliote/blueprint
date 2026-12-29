<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\QuestionTemplate;

use App\Shared\Application\QuestionTemplate\ActiveTemplateProfile;
use App\Shared\Application\QuestionTemplate\FrozenRoleTemplate;
use App\Shared\Application\QuestionTemplate\FrozenTemplateQuestion;
use PHPUnit\Framework\TestCase;

final class FrozenRoleTemplateTest extends TestCase
{
    public function testActiveTemplateProfileExposesValues(): void
    {
        self::assertSame(['BACK', 'FRONT'], ActiveTemplateProfile::values());
    }

    public function testFrozenRoleTemplateHoldsImmutableValueCopies(): void
    {
        $capturedAt = new \DateTimeImmutable('2026-03-01T12:00:00+00:00');
        $q1 = new FrozenTemplateQuestion(
            questionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11',
            themeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01',
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            label: 'Explain CQRS',
            roleTarget: 'BACK',
            required: true,
            displayOrder: 10,
        );
        $q2 = new FrozenTemplateQuestion(
            questionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b12',
            themeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01',
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            label: 'How do you review PRs?',
            roleTarget: 'ALL',
            required: false,
            displayOrder: 20,
        );

        $questions = [$q1, $q2];
        $template = new FrozenRoleTemplate(ActiveTemplateProfile::BACK, $capturedAt, $questions);

        $questions[] = $q1;
        unset($questions[0]);

        self::assertSame(ActiveTemplateProfile::BACK, $template->profile);
        self::assertSame($capturedAt, $template->capturedAt);
        self::assertSame(2, $template->totalQuestions());
        self::assertSame([$q1, $q2], $template->questions);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b11', $template->questions[0]->questionId);
        self::assertSame('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01', $template->questions[0]->themeId);
        self::assertSame('Architecture', $template->questions[0]->themeName);
        self::assertSame(1, $template->questions[0]->themeDisplayOrder);
        self::assertSame('Explain CQRS', $template->questions[0]->label);
        self::assertSame('BACK', $template->questions[0]->roleTarget);
        self::assertTrue($template->questions[0]->required);
        self::assertSame(10, $template->questions[0]->displayOrder);

        $emptyTemplate = new FrozenRoleTemplate(ActiveTemplateProfile::FRONT, $capturedAt, []);
        self::assertSame(0, $emptyTemplate->totalQuestions());
    }
}
