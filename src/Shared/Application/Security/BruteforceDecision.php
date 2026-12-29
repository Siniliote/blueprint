<?php

declare(strict_types=1);

namespace App\Shared\Application\Security;

/** @api */
final readonly class BruteforceDecision
{
    public function __construct(
        public bool $allowed,
        public int $retryAfterSeconds = 0,
        public ?\DateTimeImmutable $retryAfterAt = null,
    ) {
    }

    public static function allow(): self
    {
        return new self(allowed: true);
    }

    public static function block(int $retryAfterSeconds, ?\DateTimeImmutable $retryAfterAt = null): self
    {
        return new self(
            allowed: false,
            retryAfterSeconds: max(1, $retryAfterSeconds),
            retryAfterAt: $retryAfterAt,
        );
    }
}
