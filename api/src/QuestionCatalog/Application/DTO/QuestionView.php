<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\DTO;

/** @api */
final readonly class QuestionView
{
    public function __construct(
        public string $id,
        public string $themeId,
        public string $themeName,
        public string $label,
        public string $roleTarget,
        public bool $required,
        public int $displayOrder,
        public string $status,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }
}
