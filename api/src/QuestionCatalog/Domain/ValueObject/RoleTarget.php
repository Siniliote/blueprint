<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum RoleTarget: string
{
    use EnumValuesTrait;

    case ALL = 'ALL';
    case BACK = 'BACK';
    case FRONT = 'FRONT';

    /** @api */
    public function matchesProfile(TemplateProfile $profile): bool
    {
        return match ($this) {
            self::ALL => true,
            self::BACK => TemplateProfile::BACK === $profile,
            self::FRONT => TemplateProfile::FRONT === $profile,
        };
    }
}
