<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\AuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class SecurityUser implements UserInterface, AuthenticatedUserInterface
{
    /** @var list<string> */
    private array $roles;

    /**
     * @param non-empty-string      $identifier
     * @param list<string>          $roles
     * @param non-empty-string|null $allowedEmailDomain
     */
    public function __construct(
        private string $identifier,
        array $roles = ['ROLE_USER'],
        private ?string $allowedEmailDomain = null,
    ) {
        if ('' === trim($identifier)) {
            throw new \InvalidArgumentException('SecurityUser identifier cannot be empty.');
        }

        if (null !== $allowedEmailDomain && '' === trim($allowedEmailDomain)) {
            throw new \InvalidArgumentException('Allowed email domain cannot be empty when provided.');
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
            allowedEmailDomain: $this->allowedEmailDomain,
        );
    }
}
