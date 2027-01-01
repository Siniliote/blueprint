<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidCollaboratorNameException;
use App\Shared\Domain\ValueObject\AbstractStringValueObject;

final readonly class CollaboratorName extends AbstractStringValueObject
{
    public const int MAX_LENGTH = 120;
    public const int NORMALIZED_MAX_LENGTH = 255;

    protected static function normalize(string $value): string
    {
        return mb_trim($value);
    }

    protected static function assertValid(string $normalized, string $raw): void
    {
        if ('' === $normalized) {
            throw InvalidCollaboratorNameException::empty();
        }

        $length = mb_strlen($normalized);
        if ($length > self::MAX_LENGTH) {
            throw InvalidCollaboratorNameException::tooLong($length, self::MAX_LENGTH);
        }
    }

    public function normalized(): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', $this->value);

        return mb_strtolower(null !== $collapsed ? $collapsed : $this->value, 'UTF-8');
    }
}
