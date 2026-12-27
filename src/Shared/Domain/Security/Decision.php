<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

final readonly class Decision
{
    /**
     * @param non-empty-string     $reason
     * @param array<string, mixed> $context
     */
    public function __construct(
        public bool $granted,
        public DecisionAxis $axis,
        public string $reason,
        public array $context = [],
    ) {
        if ('' === trim($reason)) {
            throw new \InvalidArgumentException('Decision reason cannot be empty.');
        }
    }

    /**
     * @param non-empty-string     $reason
     * @param array<string, mixed> $context
     */
    public static function grant(DecisionAxis $axis, string $reason, array $context = []): self
    {
        return new self(true, $axis, $reason, $context);
    }

    /**
     * @param non-empty-string     $reason
     * @param array<string, mixed> $context
     */
    public static function deny(DecisionAxis $axis, string $reason, array $context = []): self
    {
        return new self(false, $axis, $reason, $context);
    }
}
