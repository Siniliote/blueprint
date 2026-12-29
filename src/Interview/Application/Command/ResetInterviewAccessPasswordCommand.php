<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Shared\Application\Bus\Command;
use App\Shared\Domain\Security\AuthenticatedSubject;

/** @api */
final readonly class ResetInterviewAccessPasswordCommand implements Command
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $interviewId,
        #[\SensitiveParameter]
        public string $plainPassword,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'actor' => $this->actor,
            'interviewId' => $this->interviewId,
            'plainPassword' => '[REDACTED]',
        ];
    }
}
