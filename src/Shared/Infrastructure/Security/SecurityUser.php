<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\AuthenticatedUserInterface;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class SecurityUser implements UserInterface, AuthenticatedUserInterface
{
    /** @var list<string> */
    private array $roles;

    /**
     * @param non-empty-string $identifier
     * @param list<string>     $roles
     */
    public function __construct(
        private string $identifier,
        array $roles = ['ROLE_USER'],
        private PermissionSet $permissions = new PermissionSet(),
        private SecurityScopes $scopes = new SecurityScopes(),
    ) {
        if ('' === trim($identifier)) {
            throw new \InvalidArgumentException('SecurityUser identifier cannot be empty.');
        }

        $this->roles = array_values(array_unique($roles));
    }

    public function getUserIdentifier(): string
    {
        return $this->identifier;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return $this->roles;
    }

    public function toAuthenticatedSubject(): AuthenticatedSubject
    {
        return new AuthenticatedSubject(
            identifier: $this->identifier,
            permissions: $this->permissions,
            scopes: $this->scopes,
        );
    }
}
