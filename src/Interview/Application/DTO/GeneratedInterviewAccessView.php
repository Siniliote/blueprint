<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\InterviewAccessStatus;

/** @api */
final readonly class GeneratedInterviewAccessView
{
    public function __construct(
        public string $accessUrl,
        public string $qrCodeSvg,
        public string $qrCodeDataUri,
        public ?string $generatedPassword,
        public InterviewAccessStatus $status,
        public ?\DateTimeImmutable $expiresAt,
    ) {
    }
}
