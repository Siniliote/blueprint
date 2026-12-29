<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidAccessPasswordException;
use App\Shared\Utility\Result;

final readonly class AccessPassword
{
    public const int MIN_LENGTH = 8;
    public const int MAX_LENGTH = 128;

    private function __construct(
        #[\SensitiveParameter]
        private string $value,
    ) {
    }

    /**
     * Validates an access password without silently trimming significant whitespace,
     * while rejecting empty or whitespace-only values.
     *
     * @return Result<self, InvalidAccessPasswordException>
     */
    public static function create(
        #[\SensitiveParameter]
        string $value,
    ): Result {
        if ('' === mb_trim($value)) {
            return Result::failure(InvalidAccessPasswordException::empty());
        }

        $length = mb_strlen($value, 'UTF-8');
        if ($length < self::MIN_LENGTH) {
            return Result::failure(InvalidAccessPasswordException::tooShort($length, self::MIN_LENGTH));
        }

        if ($length > self::MAX_LENGTH) {
            return Result::failure(InvalidAccessPasswordException::tooLong($length, self::MAX_LENGTH));
        }

        return Result::success(new self($value));
    }

    /** @api */
    public static function fromString(
        #[\SensitiveParameter]
        string $value,
    ): self {
        return self::create($value)->valueOrThrow();
    }

    /** @api */
    public function plainValue(): string
    {
        return $this->value;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['value' => '[REDACTED]'];
    }
}
