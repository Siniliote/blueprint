<?php

declare(strict_types=1);

namespace App\User\Domain\Listing;

use App\Shared\Utility\EnumValuesTrait;

enum UserSortField: string
{
    use EnumValuesTrait;

    case EMAIL = 'email';
    case FIRST_NAME = 'firstName';
    case LAST_NAME = 'lastName';
    case CREATED_AT = 'createdAt';
    case UPDATED_AT = 'updatedAt';
}
