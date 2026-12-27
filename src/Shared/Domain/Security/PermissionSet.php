<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

final readonly class PermissionSet
{
    /** @var array<string, Permission> */
    private array $permissions;

    public function __construct(Permission ...$permissions)
    {
        $indexed = [];
        foreach ($permissions as $permission) {
            $indexed[$permission->key()] = $permission;
        }

        $this->permissions = $indexed;
    }

    /** @api */
    public static function empty(): self
    {
        return new self();
    }

    /**
     * @param iterable<Permission> $permissions
     */
    public static function fromList(iterable $permissions): self
    {
        $list = [];
        foreach ($permissions as $permission) {
            $list[] = $permission;
        }

        return new self(...$list);
    }

    public function has(Permission $permission): bool
    {
        $existing = $this->permissions[$permission->key()] ?? null;

        return null !== $existing && $existing->equals($permission);
    }

    /** @api */
    public function isEmpty(): bool
    {
        return [] === $this->permissions;
    }

    /**
     * @api
     *
     * @return list<Permission>
     */
    public function all(): array
    {
        return array_values($this->permissions);
    }
}
