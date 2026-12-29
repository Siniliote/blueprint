<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\DTO;

use App\QuestionCatalog\Domain\ValueObject\RoleTemplateSnapshot;
use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;

/** @api */
final readonly class RoleTemplatePreviewResponse
{
    /**
     * @param list<TemplateQuestionView> $questions
     */
    public function __construct(
        public string $profile,
        public string $capturedAt,
        public int $totalQuestions,
        public array $questions,
    ) {
    }

    public static function fromSnapshot(RoleTemplateSnapshot $snapshot): self
    {
        $utc = new \DateTimeZone('UTC');

        return new self(
            profile: $snapshot->profile->value,
            capturedAt: $snapshot->capturedAt->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            totalQuestions: $snapshot->totalQuestions(),
            questions: array_map(
                static fn (TemplateQuestionSnapshot $question): TemplateQuestionView => TemplateQuestionView::fromSnapshot($question),
                $snapshot->questions,
            ),
        );
    }
}
