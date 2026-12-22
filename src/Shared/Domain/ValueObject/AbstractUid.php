<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

use Symfony\Component\Uid\Uuid;

abstract readonly class AbstractUid implements \Stringable
{
    final protected function __construct(
        private Uuid $value,
    ) {
    }

    public static function generate(): static
    {
        return new static(Uuid::v7());
    }

    public static function fromUuid(Uuid $uuid): static
    {
        return new static($uuid);
    }

    public static function fromString(string $value): static
    {
        try {
            return new static(Uuid::fromString(trim($value)));
        } catch (\InvalidArgumentException $e) {
            throw static::invalidException($value, $e);
        }
    }

    public function toUuid(): Uuid
    {
        return $this->value;
    }

    public function toString(): string
    {
        return $this->value->toRfc4122();
    }

    public function equals(self $other): bool
    {
        return $other instanceof static && $this->value->equals($other->value);
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    protected static function invalidException(string $value, \Throwable $previous): \Throwable
    {
        return new \InvalidArgumentException(sprintf('Invalid UUID "%s".', $value), previous: $previous);
    }
}
