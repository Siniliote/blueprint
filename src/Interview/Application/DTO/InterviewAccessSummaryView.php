<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

/** @api */
final readonly class InterviewAccessSummaryView
{
    public function __construct(
        public string $status,
        public ?string $expiresAt,
        public ?string $revokedAt,
        public ?string $lastAccessedAt,
    ) {
    }
}
