<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Service;

use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;

interface QuestionCatalogIdGenerator
{
    public function nextThemeId(): ThemeId;

    public function nextQuestionId(): QuestionId;
}
