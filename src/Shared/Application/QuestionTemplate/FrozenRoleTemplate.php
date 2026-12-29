<?php

declare(strict_types=1);

namespace App\Shared\Application\QuestionTemplate;

/** @api */
final readonly class FrozenRoleTemplate
{
    /**
     * @param list<FrozenTemplateQuestion> $questions
     */
    public function __construct(
        public ActiveTemplateProfile $profile,
        public \DateTimeImmutable $capturedAt,
        public array $questions,
    ) {
    }

    public function totalQuestions(): int
    {
        return \count($this->questions);
    }
}
