<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;

interface QuestionThemeFinderInterface
{
    public function findById(ThemeId $id): ?QuestionThemeView;

    /**
     * @return list<QuestionThemeView>
     */
    public function findAll(?ThemeStatus $status = null): array;
}
