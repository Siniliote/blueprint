<?php

declare(strict_types=1);

namespace App\Shared\Application\QuestionTemplate;

/** @api */
final readonly class FrozenTemplateQuestion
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
}
