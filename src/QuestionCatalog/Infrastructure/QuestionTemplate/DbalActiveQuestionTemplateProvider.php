<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\QuestionTemplate;

use App\QuestionCatalog\Application\Query\TemplatePreviewFinderInterface;
use App\QuestionCatalog\Domain\ValueObject\RoleTemplateSnapshot;
use App\QuestionCatalog\Domain\ValueObject\TemplateProfile;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;
use App\Shared\Application\QuestionTemplate\ActiveQuestionTemplateProviderInterface;
use App\Shared\Application\QuestionTemplate\ActiveTemplateProfile;
use App\Shared\Application\QuestionTemplate\FrozenRoleTemplate;
use App\Shared\Application\QuestionTemplate\FrozenTemplateQuestion;
use Psr\Clock\ClockInterface;

final readonly class DbalActiveQuestionTemplateProvider implements ActiveQuestionTemplateProviderInterface
{
    public function __construct(
        private TemplatePreviewFinderInterface $templatePreviewFinder,
        private ClockInterface $clock,
    ) {
    }

    public function captureForProfile(ActiveTemplateProfile $profile): FrozenRoleTemplate
    {
        $templateProfile = match ($profile) {
            ActiveTemplateProfile::BACK => TemplateProfile::BACK,
            ActiveTemplateProfile::FRONT => TemplateProfile::FRONT,
        };

        $snapshot = new RoleTemplateSnapshot(
            profile: $templateProfile,
            capturedAt: $this->clock->now()->setTimezone(new \DateTimeZone('UTC')),
            questions: $this->templatePreviewFinder->findActiveQuestionsForProfile($templateProfile),
        );

        return new FrozenRoleTemplate(
            profile: $profile,
            capturedAt: $snapshot->capturedAt,
            questions: array_map(
                static fn (TemplateQuestionSnapshot $question): FrozenTemplateQuestion => new FrozenTemplateQuestion(
                    questionId: $question->questionId->toString(),
                    themeId: $question->themeId->toString(),
                    themeName: $question->themeName,
                    themeDisplayOrder: $question->themeDisplayOrder,
                    label: $question->label,
                    roleTarget: $question->roleTarget->value,
                    required: $question->required,
                    displayOrder: $question->displayOrder,
                ),
                $snapshot->questions,
            ),
        );
    }
}
