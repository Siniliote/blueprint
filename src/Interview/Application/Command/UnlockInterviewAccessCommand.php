<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Shared\Application\Bus\Command;

/** @api */
final readonly class UnlockInterviewAccessCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter]
        public string $plainAccessToken,
        #[\SensitiveParameter]
        public string $plainPassword,
        public string $clientIp,
        public string $sessionId,
        #[\SensitiveParameter]
        public string $plainSessionToken,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'plainAccessToken' => '[REDACTED]',
            'plainPassword' => '[REDACTED]',
            'clientIp' => $this->clientIp,
            'sessionId' => $this->sessionId,
            'plainSessionToken' => '[REDACTED]',
        ];
    }
}
