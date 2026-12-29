<?php

declare(strict_types=1);

namespace App\Interview\Domain\ValueObject;

use App\Shared\Utility\EnumValuesTrait;

enum LeadFeedbackVisibility: string
{
    use EnumValuesTrait;

    case NONE = 'NONE';
    case DRAFT = 'DRAFT';
    case SHARED = 'SHARED';
}
