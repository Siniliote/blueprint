<?php

declare(strict_types=1);

namespace App\Shared\Domain\Pagination;

enum SortDirection: string
{
    case ASC = 'asc';
    case DESC = 'desc';
}
