<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\DTO;

use App\QuestionCatalog\Domain\Entity\Question;

/** @api */
final readonly class QuestionListItemResponse
{
    public function __construct(
        public string $id,
        public string $themeId,
        public string $themeName,
        public string $themeStatus,
        public int $themeDisplayOrder,
        public string $label,
        public string $roleTarget,
        public bool $required,
        public int $displayOrder,
        public string $status,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(Question $question, QuestionThemeSummary $themeSummary): self
    {
        $utc = new \DateTimeZone('UTC');

        return new self(
            id: $question->id()->toString(),
            themeId: $themeSummary->id,
            themeName: $themeSummary->name,
            themeStatus: $themeSummary->status,
            themeDisplayOrder: $themeSummary->displayOrder,
            label: $question->label()->toString(),
            roleTarget: $question->roleTarget()->value,
            required: $question->isRequired(),
            displayOrder: $question->displayOrder()->value,
            status: $question->status()->value,
            createdAt: $question->createdAt()->setTimezone($utc)->format(\DateTimeInterface::ATOM),
            updatedAt: $question->updatedAt()->setTimezone($utc)->format(\DateTimeInterface::ATOM),
        );
    }
}
