<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\QuestionCatalog\Domain\Exception\InvalidQuestionLabelException;
use App\Shared\Domain\ValueObject\AbstractStringValueObject;

final readonly class QuestionLabel extends AbstractStringValueObject
{
    public const int MAX_LENGTH = 500;

    protected static function normalize(string $value): string
    {
        return mb_trim($value);
    }

    protected static function assertValid(string $normalized, string $raw): void
    {
        if ('' === $normalized) {
            throw InvalidQuestionLabelException::empty();
        }

        $length = mb_strlen($normalized);
        if ($length > self::MAX_LENGTH) {
            throw InvalidQuestionLabelException::tooLong($length, self::MAX_LENGTH);
        }
    }
}
