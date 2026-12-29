<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

use App\Interview\Domain\ValueObject\InterviewAccessStatus;

/** @api */
final readonly class ResetAccessPasswordView
{
    public function __construct(
        public InterviewAccessStatus $status,
        public ?string $generatedPassword,
        public ?\DateTimeImmutable $expiresAt,
    ) {
    }
}
