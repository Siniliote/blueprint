<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Pagination;

enum TestSortField: string
{
    case NAME = 'name';
    case CREATED_AT = 'createdAt';
}
