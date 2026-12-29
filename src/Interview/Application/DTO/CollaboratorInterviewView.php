<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewStatus;

/** @api */
final readonly class CollaboratorInterviewView
{
    /**
     * @param list<CollaboratorInterviewQuestionView> $questions
     */
    public function __construct(
        public string $interviewId,
        public string $collaboratorName,
        public CollaboratorProfile $collaboratorProfile,
        public string $period,
        public InterviewStatus $status,
        public \DateTimeImmutable $templateCapturedAt,
        public array $questions,
    ) {
    }
}
