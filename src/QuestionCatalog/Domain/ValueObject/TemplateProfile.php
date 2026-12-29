<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\QuestionCatalog\Domain\Exception\InvalidTemplateProfileException;
use App\Shared\Utility\EnumValuesTrait;
use App\Shared\Utility\Result;

enum TemplateProfile: string
{
    use EnumValuesTrait;

    case BACK = 'BACK';
    case FRONT = 'FRONT';

    /**
     * Strictly resolves a template profile without trimming or case folding (fail-closed).
     *
     * @return Result<self, InvalidTemplateProfileException>
     */
    public static function create(string $value): Result
    {
        $resolved = self::tryFrom($value);
        if (null === $resolved) {
            return Result::failure(InvalidTemplateProfileException::fromString($value));
        }

        return Result::success($resolved);
    }

    public static function fromString(string $value): self
    {
        return self::create($value)->valueOrThrow();
    }

    /**
     * @api
     *
     * @return non-empty-list<RoleTarget>
     */
    public function includedRoleTargets(): array
    {
        return match ($this) {
            self::BACK => [RoleTarget::ALL, RoleTarget::BACK],
            self::FRONT => [RoleTarget::ALL, RoleTarget::FRONT],
        };
    }
}
