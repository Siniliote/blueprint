<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

/**
 * Immutable server-side representation of the authenticated caller and its security perimeter.
 */
final readonly class AuthenticatedSubject
{
    /**
     * @param non-empty-string      $identifier
     * @param non-empty-string|null $allowedEmailDomain
     */
    public function __construct(
        public string $identifier,
        public ?string $allowedEmailDomain = null,
    ) {
        if ('' === trim($identifier)) {
            throw new \InvalidArgumentException('Authenticated subject identifier cannot be empty.');
        }

        if (null !== $allowedEmailDomain && '' === trim($allowedEmailDomain)) {
            throw new \InvalidArgumentException('Allowed email domain cannot be empty when provided.');
        }
    }
}
