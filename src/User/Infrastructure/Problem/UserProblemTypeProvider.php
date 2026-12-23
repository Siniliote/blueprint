<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Problem;

use App\Shared\Problem\ProblemTypeProviderInterface;

final readonly class UserProblemTypeProvider implements ProblemTypeProviderInterface
{
    public function provide(): array
    {
        return UserProblemType::cases();
    }
}
