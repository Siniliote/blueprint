<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

final readonly class FrozenQuestionData
{
    public function __construct(
        public string $sourceQuestionId,
        public string $sourceThemeId,
        public string $themeName,
        public int $themeDisplayOrder,
        public string $questionLabel,
        public string $roleTarget,
        public bool $required,
        public int $displayOrder,
    ) {
    }
}
