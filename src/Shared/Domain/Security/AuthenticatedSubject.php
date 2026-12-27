<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

/**
 * Immutable server-side representation of the authenticated caller, its permissions, and its security scopes.
 */
final readonly class AuthenticatedSubject
{
    /**
     * @param non-empty-string $identifier
     */
    public function __construct(
        public string $identifier,
        public PermissionSet $permissions = new PermissionSet(),
        /** @api */
        public SecurityScopes $scopes = new SecurityScopes(),
    ) {
        if ('' === trim($identifier)) {
            throw new \InvalidArgumentException('Authenticated subject identifier cannot be empty.');
        }
    }
}
