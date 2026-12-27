<?php

declare(strict_types=1);

namespace App\User\Domain\Listing;

enum UserSortField: string
{
    case EMAIL = 'email';
    case FIRST_NAME = 'firstName';
    case LAST_NAME = 'lastName';
    case CREATED_AT = 'createdAt';
    case UPDATED_AT = 'updatedAt';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $field): string => $field->value,
            self::cases(),
        );
    }
}
