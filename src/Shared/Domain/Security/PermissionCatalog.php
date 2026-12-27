<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

final readonly class PermissionCatalog
{
    /** @var array<non-empty-string, PermissionNodeInterface> */
    private array $nodesByValue;

    /**
     * @param iterable<PermissionNodeProviderInterface> $providers
     */
    public function __construct(iterable $providers = [])
    {
        $nodesByValue = [];

        foreach ($providers as $provider) {
            $nodesByValue = $this->registerProviderNodes($provider, $nodesByValue);
        }

        $this->nodesByValue = $nodesByValue;
    }

    public function findNode(string $value): ?PermissionNodeInterface
    {
        return $this->nodesByValue[$value] ?? null;
    }

    /**
     * @api
     *
     * @return list<PermissionNodeInterface>
     */
    public function all(): array
    {
        return array_values($this->nodesByValue);
    }

    /**
     * @param array<non-empty-string, PermissionNodeInterface> $nodesByValue
     *
     * @return array<non-empty-string, PermissionNodeInterface>
     */
    private function registerProviderNodes(
        PermissionNodeProviderInterface $provider,
        array $nodesByValue,
    ): array {
        foreach ($provider->provide() as $node) {
            $value = $node->value();
            if ('' === trim($value)) {
                throw new \LogicException(sprintf('Permission node "%s::%s" cannot have an empty value.', $node::class, $node->name));
            }

            if (array_key_exists($value, $nodesByValue) && $nodesByValue[$value] !== $node) {
                $existing = $nodesByValue[$value];

                throw new \LogicException(sprintf('Duplicate permission node value "%s" declared by "%s::%s" and "%s::%s".', $value, $existing::class, $existing->name, $node::class, $node->name));
            }

            $nodesByValue[$value] = $node;
        }

        return $nodesByValue;
    }
}
