<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\DTO;

use App\QuestionCatalog\Domain\ValueObject\TemplateQuestionSnapshot;

/** @api */
final readonly class TemplateQuestionView
{
    public function __construct(
        public string $questionId,
        public string $themeId,
        public string $themeName,
        public int $themeDisplayOrder,
        public string $label,
        public string $roleTarget,
        public bool $required,
        public int $displayOrder,
    ) {
    }

    public static function fromSnapshot(TemplateQuestionSnapshot $snapshot): self
    {
        return new self(
            questionId: $snapshot->questionId->toString(),
            themeId: $snapshot->themeId->toString(),
            themeName: $snapshot->themeName,
            themeDisplayOrder: $snapshot->themeDisplayOrder,
            label: $snapshot->label,
            roleTarget: $snapshot->roleTarget->value,
            required: $snapshot->required,
            displayOrder: $snapshot->displayOrder,
        );
    }
}
