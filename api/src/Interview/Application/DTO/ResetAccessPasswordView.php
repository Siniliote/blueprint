<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\InterviewAccessStatus;

/** @api */
final readonly class ResetAccessPasswordView
{
    public function __construct(
        public InterviewAccessStatus $status,
        #[\SensitiveParameter]
        public ?string $generatedPassword,
        public ?\DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'status' => $this->status,
            'generatedPassword' => null !== $this->generatedPassword ? '[REDACTED]' : null,
            'expiresAt' => $this->expiresAt,
        ];
    }
}
