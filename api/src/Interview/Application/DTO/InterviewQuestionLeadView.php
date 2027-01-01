<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

/** @api */
final readonly class InterviewQuestionLeadView
{
    public function __construct(
        public string $id,
        public string $sourceQuestionId,
        public string $sourceThemeId,
        public string $themeName,
        public int $themeDisplayOrder,
        public string $label,
        public string $roleTarget,
        public bool $required,
        public int $displayOrder,
        public ?string $collaboratorAnswer,
        public ?string $leadFeedbackDraft,
        public ?string $leadFeedbackShared,
        public string $leadFeedbackVisibility,
        public ?string $privateNote,
    ) {
    }
}
