<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

/** @api */
final readonly class CollaboratorAccessScope implements SecurityScopeInterface
{
    public function __construct(
        public string $collaboratorId,
        public string $interviewId,
        public string $sessionId,
    ) {
    }

    public function collaboratorId(): string
    {
        return $this->collaboratorId;
    }

    public function interviewId(): string
    {
        return $this->interviewId;
    }

    public function sessionId(): string
    {
        return $this->sessionId;
    }
}
