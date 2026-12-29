<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Problem\ProblemDetails;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ChainProblemResolver
{
    /**
     * @param iterable<ProblemResolverInterface> $resolvers
     */
    public function __construct(
        #[AutowireIterator('app.problem_resolver')]
        private iterable $resolvers,
        private FallbackResolver $fallbackResolver,
    ) {
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        foreach ($this->resolvers as $resolver) {
            if ($resolver->supports($throwable)) {
                return $resolver->resolve($throwable, $instance);
            }
        }

        return $this->fallbackResolver->resolve($throwable, $instance);
    }

    /**
     * @return array<string, string>
     */
    public function resolveHeaders(\Throwable $throwable): array
    {
        foreach ($this->resolvers as $resolver) {
            if ($resolver->supports($throwable)) {
                if ($resolver instanceof HttpHeadersAwareProblemInterface) {
                    return $resolver->resolveHeaders($throwable);
                }

                return [];
            }
        }

        return [];
    }
}
