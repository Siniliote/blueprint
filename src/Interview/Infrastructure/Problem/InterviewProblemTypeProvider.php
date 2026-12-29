<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Problem;

use App\Shared\Problem\ProblemTypeProviderInterface;

final readonly class InterviewProblemTypeProvider implements ProblemTypeProviderInterface
{
    public function provide(): array
    {
        return InterviewProblemType::cases();
    }
}
