<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

use App\User\Domain\Exception\InvalidUserIdException;
use Symfony\Component\Uid\Uuid;

final readonly class UserId implements \Stringable
{
    private function __construct(
        private Uuid $value,
    ) {
    }

    public static function generate(): self
    {
        return new self(Uuid::v7());
    }

    public static function fromUuid(Uuid $uuid): self
    {
        return new self($uuid);
    }

    public static function fromString(string $value): self
    {
        try {
            return new self(Uuid::fromString(trim($value)));
        } catch (\InvalidArgumentException) {
            throw InvalidUserIdException::fromString($value);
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
        return $this->value->equals($other->value);
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
