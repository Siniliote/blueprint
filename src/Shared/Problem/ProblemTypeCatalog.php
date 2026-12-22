<?php

declare(strict_types=1);

namespace App\Shared\Problem;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ProblemTypeCatalog
{
    public const string ABOUT_BLANK = 'about:blank';

    private string $baseUri;

    public function __construct(
        #[Autowire('%env(default::DEFAULT_URI)%')]
        string $baseUri = '',
    ) {
        $this->baseUri = rtrim($baseUri, '/');
    }

    public function typeUri(ProblemType $type): string
    {
        $slug = $type->slug();

        if (null === $slug) {
            return self::ABOUT_BLANK;
        }

        return sprintf('%s/problems/%s', $this->baseUri, $slug);
    }

    public function findBySlug(string $slug): ?ProblemType
    {
        return ProblemType::fromSlug($slug);
    }

    /**
     * @return list<ProblemType>
     */
    public function allDocumented(): array
    {
        return array_values(array_filter(
            ProblemType::cases(),
            static fn (ProblemType $type): bool => null !== $type->slug(),
        ));
    }
}
