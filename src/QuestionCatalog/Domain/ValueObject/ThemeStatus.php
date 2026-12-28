<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum ThemeStatus: string
{
    use EnumValuesTrait;

    case VISIBLE = 'VISIBLE';
    case HIDDEN = 'HIDDEN';
}
