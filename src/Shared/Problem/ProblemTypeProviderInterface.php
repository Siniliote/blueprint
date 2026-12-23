<?php

declare(strict_types=1);

namespace App\Shared\Problem;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.problem_type_provider')]
interface ProblemTypeProviderInterface
{
    /**
     * @return list<ProblemTypeInterface>
     */
    public function provide(): array;
}
