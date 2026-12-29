<?php

declare(strict_types=1);

namespace App\Interview\Application\DTO;

/** @api */
final readonly class UnlockedSessionMetadataView
{
    public function __construct(
        public \DateTimeImmutable $expiresAt,
        public \DateTimeImmutable $absoluteExpiresAt,
    ) {
    }
}
