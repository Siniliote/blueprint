<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum CollaboratorFeedbackStatus: string
{
    use EnumValuesTrait;

    case NONE = 'NONE';
    case IN_PROGRESS = 'IN_PROGRESS';
    case SHARED = 'SHARED';
}
