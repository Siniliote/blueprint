<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\CollaboratorFeedbackStatus;

/** @api */
final readonly class CollaboratorInterviewQuestionView
{
    public function __construct(
        public string $entryId,
        public string $themeName,
        public int $themeDisplayOrder,
        public string $label,
        public bool $required,
        public int $displayOrder,
        public ?string $answer,
        public CollaboratorFeedbackStatus $feedbackStatus,
        public ?string $sharedFeedback,
    ) {
    }
}
