<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

use App\Shared\Utility\Result;

abstract readonly class AbstractStringValueObject implements \Stringable
{
    public string $value;

    final protected function __construct(string $value)
    {
        $this->value = $value;
    }

    /**
     * @return Result<static, \DomainException>
     */
    final public static function create(string $value): Result
    {
        $normalized = static::normalize($value);

        try {
            static::assertValid($normalized, $value);

            return Result::success(new static($normalized));
        } catch (\DomainException $e) {
            return Result::failure($e);
        }
    }

    final public static function fromString(string $value): static
    {
        return static::create($value)->valueOrThrow();
    }

    /**
     * Reconstitutes a value object from trusted storage without re-running domain validation,
     * so tightening validation rules later never breaks hydration of historical rows.
     */
    final public static function fromPersistence(string $value): static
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

    /**
     * @throws \DomainException
     */
    abstract protected static function assertValid(string $normalized, string $raw): void;
}
