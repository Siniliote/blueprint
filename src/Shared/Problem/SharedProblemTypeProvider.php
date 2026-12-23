<?php

declare(strict_types=1);

namespace App\Shared\Problem;

final readonly class SharedProblemTypeProvider implements ProblemTypeProviderInterface
{
    public function provide(): array
    {
        return ProblemType::cases();
    }
}
