<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum QuestionStatus: string
{
    use EnumValuesTrait;

    case ACTIVE = 'ACTIVE';
    case INACTIVE = 'INACTIVE';
}
