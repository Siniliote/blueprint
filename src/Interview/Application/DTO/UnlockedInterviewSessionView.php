<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

/** @api */
final readonly class UnlockedInterviewSessionView
{
    public function __construct(
        #[\SensitiveParameter]
        public string $accessToken,
        public string $tokenType,
        public \DateTimeImmutable $expiresAt,
        public \DateTimeImmutable $absoluteExpiresAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'accessToken' => '[REDACTED]',
            'tokenType' => $this->tokenType,
            'expiresAt' => $this->expiresAt,
            'absoluteExpiresAt' => $this->absoluteExpiresAt,
        ];
    }
}
