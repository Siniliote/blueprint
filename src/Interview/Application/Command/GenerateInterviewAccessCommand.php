<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Shared\Application\Bus\Command;
use App\Shared\Domain\Security\AuthenticatedSubject;

/** @api */
final readonly class GenerateInterviewAccessCommand implements Command
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $accessId,
        public string $interviewId,
        #[\SensitiveParameter]
        public string $plainAccessToken,
        #[\SensitiveParameter]
        public string $plainPassword,
        public ?\DateTimeImmutable $expiresAt = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'actor' => $this->actor,
            'accessId' => $this->accessId,
            'interviewId' => $this->interviewId,
            'plainAccessToken' => '[REDACTED]',
            'plainPassword' => '[REDACTED]',
            'expiresAt' => $this->expiresAt,
        ];
    }
}
