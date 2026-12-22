<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Problem\ProblemDetails;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.problem_resolver')]
interface ProblemResolverInterface
{
    public function supports(\Throwable $throwable): bool;

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails;
}
