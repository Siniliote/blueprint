<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Listing;

use App\Shared\Utility\EnumValuesTrait;

enum QuestionSortField: string
{
    use EnumValuesTrait;

    case DISPLAY_ORDER = 'displayOrder';
    case CREATED_AT = 'createdAt';
    case UPDATED_AT = 'updatedAt';
    case LABEL = 'label';
    case ROLE_TARGET = 'roleTarget';
    case STATUS = 'status';
}
