<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

final readonly class TemplateQuestionSnapshot
{
    public function __construct(
        public QuestionId $questionId,
        public ThemeId $themeId,
        public string $themeName,
        public int $themeDisplayOrder,
        public string $label,
        public RoleTarget $roleTarget,
        public bool $required,
        public int $displayOrder,
    ) {
    }
}
