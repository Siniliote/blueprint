<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\InterviewAccessStatus;

/** @api */
final readonly class GeneratedInterviewAccessView
{
    public function __construct(
        #[\SensitiveParameter]
        public string $accessUrl,
        #[\SensitiveParameter]
        public string $qrCodeSvg,
        #[\SensitiveParameter]
        public string $qrCodeDataUri,
        #[\SensitiveParameter]
        public ?string $generatedPassword,
        public InterviewAccessStatus $status,
        public ?\DateTimeImmutable $expiresAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'accessUrl' => '[REDACTED]',
            'qrCodeSvg' => '[REDACTED]',
            'qrCodeDataUri' => '[REDACTED]',
            'generatedPassword' => null !== $this->generatedPassword ? '[REDACTED]' : null,
            'status' => $this->status,
            'expiresAt' => $this->expiresAt,
        ];
    }
}
