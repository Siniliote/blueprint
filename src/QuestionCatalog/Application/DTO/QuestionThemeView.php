<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\DTO;

/** @api */
final readonly class QuestionThemeView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $status,
        public int $displayOrder,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }
}
