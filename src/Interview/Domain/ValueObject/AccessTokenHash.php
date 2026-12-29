<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Shared\Domain\ValueObject\AbstractStringValueObject;

final readonly class AccessTokenHash extends AbstractStringValueObject
{
    public const int LENGTH = 64;

    protected static function normalize(string $value): string
    {
        // Strict fail-closed validation: do not trim or alter a SHA-256 hex digest.
        return $value;
    }

    protected static function assertValid(string $normalized, string $raw): void
    {
        if (1 !== preg_match('/\A[0-9a-f]{64}\z/', $normalized)) {
            throw new \DomainException('Access token hash must be a 64-character lowercase hexadecimal SHA-256 digest.');
        }
    }
}
