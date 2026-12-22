<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

use App\User\Domain\Exception\InvalidEmailException;

final readonly class Email implements \Stringable
{
    private string $value;

    private function __construct(string $value)
    {
        $normalized = strtolower(trim($value));

        if ('' === $normalized || false === filter_var($normalized, \FILTER_VALIDATE_EMAIL)) {
            throw InvalidEmailException::fromString($value);
        }

        $this->value = $normalized;
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
