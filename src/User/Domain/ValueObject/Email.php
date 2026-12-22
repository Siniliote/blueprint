<?php

declare(strict_types=1);

namespace App\User\Domain\ValueObject;

use App\Shared\Domain\ValueObject\AbstractStringValueObject;
use App\User\Domain\Exception\InvalidEmailException;

final readonly class Email extends AbstractStringValueObject
{
    public const int MAX_LENGTH = 180;

    protected static function normalize(string $value): string
    {
        return mb_strtolower(mb_trim($value));
    }

    protected static function assertValid(string $normalized, string $raw): void
    {
        if ('' === $normalized || mb_strlen($normalized) > self::MAX_LENGTH || false === filter_var($normalized, \FILTER_VALIDATE_EMAIL)) {
            throw InvalidEmailException::fromString($raw);
        }
    }
}
