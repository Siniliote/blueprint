<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Problem;

use App\Shared\Problem\ProblemTypeProviderInterface;

final readonly class QuestionCatalogProblemTypeProvider implements ProblemTypeProviderInterface
{
    public function provide(): array
    {
        return QuestionCatalogProblemType::cases();
    }
}
