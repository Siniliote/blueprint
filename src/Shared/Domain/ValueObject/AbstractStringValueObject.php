<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

abstract readonly class AbstractStringValueObject implements \Stringable
{
    public string $value;

    final protected function __construct(string $value)
    {
        $normalized = static::normalize($value);
        static::assertValid($normalized, $value);

        $this->value = $normalized;
    }

    public static function fromString(string $value): static
    {
        return new static($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $other instanceof static && $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    protected static function normalize(string $value): string
    {
        return trim($value);
    }

    abstract protected static function assertValid(string $normalized, string $raw): void;
}
