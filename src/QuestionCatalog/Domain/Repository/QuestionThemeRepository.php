<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Repository;

use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;

interface QuestionThemeRepository
{
    public function save(QuestionTheme $theme): void;

    public function findById(ThemeId $id): ?QuestionTheme;

    public function existsByNormalizedName(string $normalizedName): bool;

    public function existsByNormalizedNameExcludingId(string $normalizedName, ThemeId $excludedId): bool;
}
