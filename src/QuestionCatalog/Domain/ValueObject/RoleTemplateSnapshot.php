<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

final readonly class RoleTemplateSnapshot
{
    /**
     * @param list<TemplateQuestionSnapshot> $questions
     */
    public function __construct(
        public TemplateProfile $profile,
        public \DateTimeImmutable $capturedAt,
        public array $questions,
    ) {
    }

    public function totalQuestions(): int
    {
        return \count($this->questions);
    }
}
