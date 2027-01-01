<?php

declare(strict_types=1);

namespace App\Shared\Problem;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final readonly class ProblemTypeCatalog
{
    public const string ABOUT_BLANK = 'about:blank';

    private string $baseUri;

    /** @var list<ProblemTypeInterface> */
    private array $types;

    /**
     * @param iterable<ProblemTypeProviderInterface> $providers
     */
    public function __construct(
        #[Autowire('%env(default::DEFAULT_URI)%')]
        string $baseUri = '',
        #[AutowireIterator('app.problem_type_provider')]
        iterable $providers = [],
    ) {
        $this->baseUri = rtrim($baseUri, '/');

        $collected = [];
        foreach ($providers as $provider) {
            foreach ($provider->provide() as $type) {
                $collected[] = $type;
            }
        }

        $this->types = [] !== $collected ? $collected : ProblemType::cases();
    }

    public function typeUri(ProblemTypeInterface $type): string
    {
        $slug = $type->slug();

        if (null === $slug) {
            return self::ABOUT_BLANK;
        }

        return sprintf('%s/problems/%s', $this->baseUri, $slug);
    }

    public function findBySlug(string $slug): ?ProblemTypeInterface
    {
        foreach ($this->types as $type) {
            if ($type->slug() === $slug) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @return list<ProblemTypeInterface>
     */
    public function allDocumented(): array
    {
        return array_values(array_filter(
            $this->types,
            static fn (ProblemTypeInterface $type): bool => null !== $type->slug(),
        ));
    }
}
