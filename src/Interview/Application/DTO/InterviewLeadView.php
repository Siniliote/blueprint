<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

/** @api */
final readonly class InterviewLeadView
{
    /**
     * @param list<InterviewQuestionLeadView> $questions
     */
    public function __construct(
        public string $id,
        public string $collaboratorId,
        public string $collaboratorName,
        public string $collaboratorProfile,
        public string $period,
        public string $status,
        public string $templateCapturedAt,
        public ?string $lastCollaboratorAccessedAt,
        public InterviewAccessSummaryView $access,
        public array $questions,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }
}
