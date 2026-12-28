<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Security;

use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\Shared\Domain\Security\SecurityScopeInterface;

final readonly class ActorRoleScope implements SecurityScopeInterface
{
    public function __construct(
        public ActorRole $role,
    ) {
    }

    /** @api */
    public static function fromRole(ActorRole $role): self
    {
        return new self($role);
    }

    /**
     * Strictly resolves an actor role without trimming or case folding (fail-closed).
     *
     * @api
     */
    public static function fromString(string $role): self
    {
        $resolved = ActorRole::tryFrom($role);
        if (null === $resolved) {
            throw new \InvalidArgumentException(sprintf('Invalid actor role "%s".', $role));
        }

        return new self($resolved);
    }

    public function role(): ActorRole
    {
        return $this->role;
    }

    public function isLead(): bool
    {
        return ActorRole::LEAD === $this->role;
    }
}
