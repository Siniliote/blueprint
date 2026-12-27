<?php

declare(strict_types=1);

namespace App\Shared\Domain\Pagination;

use App\Shared\Utility\EnumValuesTrait;

enum SortDirection: string
{
    use EnumValuesTrait;

    case ASC = 'asc';
    case DESC = 'desc';
}
