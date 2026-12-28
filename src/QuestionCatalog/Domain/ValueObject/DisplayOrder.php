<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\QuestionCatalog\Domain\Exception\InvalidDisplayOrderException;
use App\Shared\Utility\Result;

final readonly class DisplayOrder
{
    private function __construct(
        public int $value,
    ) {
    }

    /**
     * @return Result<self, InvalidDisplayOrderException>
     */
    public static function create(int $value): Result
    {
        if ($value < 0) {
            return Result::failure(InvalidDisplayOrderException::negative($value));
        }

        return Result::success(new self($value));
    }

    public static function fromInt(int $value): self
    {
        return self::create($value)->valueOrThrow();
    }

    /** @api */
    public function toInt(): int
    {
        return $this->value;
    }

    /** @api */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
