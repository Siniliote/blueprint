<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Id;

use App\QuestionCatalog\Domain\Service\QuestionCatalogIdGenerator;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;

final readonly class SymfonyQuestionCatalogIdGenerator implements QuestionCatalogIdGenerator
{
    public function nextThemeId(): ThemeId
    {
        return ThemeId::generate();
    }

    public function nextQuestionId(): QuestionId
    {
        return QuestionId::generate();
    }
}
