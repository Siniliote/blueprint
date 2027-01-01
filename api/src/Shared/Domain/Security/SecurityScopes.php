<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

final readonly class SecurityScopes
{
    /** @var array<class-string<SecurityScopeInterface>, SecurityScopeInterface> */
    private array $scopes;

    public function __construct(SecurityScopeInterface ...$scopes)
    {
        $indexed = [];
        foreach ($scopes as $scope) {
            $class = $scope::class;
            if (array_key_exists($class, $indexed)) {
                throw new \InvalidArgumentException(sprintf('Duplicate security scope of type "%s".', $class));
            }
            $indexed[$class] = $scope;
        }

        $this->scopes = $indexed;
    }

    /** @api */
    public static function empty(): self
    {
        return new self();
    }

    /**
     * @param iterable<SecurityScopeInterface> $scopes
     */
    public static function fromList(iterable $scopes): self
    {
        $list = [];
        foreach ($scopes as $scope) {
            $list[] = $scope;
        }

        return new self(...$list);
    }

    /**
     * @api
     *
     * @template T of SecurityScopeInterface
     *
     * @param class-string<T> $scopeClass
     *
     * @return T|null
     */
    public function get(string $scopeClass): ?SecurityScopeInterface
    {
        $scope = $this->scopes[$scopeClass] ?? null;

        if (!$scope instanceof $scopeClass) {
            return null;
        }

        return $scope;
    }

    /**
     * @api
     *
     * @param class-string<SecurityScopeInterface> $scopeClass
     */
    public function has(string $scopeClass): bool
    {
        return array_key_exists($scopeClass, $this->scopes);
    }

    /** @api */
    public function isEmpty(): bool
    {
        return [] === $this->scopes;
    }

    /**
     * @api
     *
     * @return list<SecurityScopeInterface>
     */
    public function all(): array
    {
        return array_values($this->scopes);
    }
}
