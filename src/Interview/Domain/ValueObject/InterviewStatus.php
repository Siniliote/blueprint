<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum InterviewStatus: string
{
    use EnumValuesTrait;

    case PREPARATION = 'PREPARATION';
    case IN_PROGRESS = 'IN_PROGRESS';
    case CLOSED = 'CLOSED';
}
