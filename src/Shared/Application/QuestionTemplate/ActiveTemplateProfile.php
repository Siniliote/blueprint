<?php

declare(strict_types=1);

namespace App\Shared\Application\QuestionTemplate;

use App\Shared\Utility\EnumValuesTrait;

/** @api */
enum ActiveTemplateProfile: string
{
    use EnumValuesTrait;

    case BACK = 'BACK';
    case FRONT = 'FRONT';
}
