<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Interview\Domain\Exception\InvalidCollaboratorProfileException;
use App\Shared\Utility\EnumValuesTrait;
use App\Shared\Utility\Result;

enum CollaboratorProfile: string
{
    use EnumValuesTrait;

    case BACK = 'BACK';
    case FRONT = 'FRONT';

    /**
     * Strictly resolves a collaborator profile without trimming or case folding (fail-closed).
     *
     * @return Result<self, InvalidCollaboratorProfileException>
     */
    public static function create(string $value): Result
    {
        $resolved = self::tryFrom($value);
        if (null === $resolved) {
            return Result::failure(InvalidCollaboratorProfileException::fromString($value));
        }

        return Result::success($resolved);
    }

    public static function fromString(string $value): self
    {
        return self::create($value)->valueOrThrow();
    }
}
