<?php

declare(strict_types=1);

namespace App\Interview\Domain\Listing;

use App\Shared\Utility\EnumValuesTrait;

enum InterviewSortField: string
{
    use EnumValuesTrait;

    case CREATED_AT = 'createdAt';
    case UPDATED_AT = 'updatedAt';
    case PERIOD = 'period';
    case STATUS = 'status';
    case LAST_ACCESSED_AT = 'lastAccessedAt';
}
