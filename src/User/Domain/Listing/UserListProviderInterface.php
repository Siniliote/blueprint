<?php

declare(strict_types=1);

namespace App\User\Domain\Listing;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use App\User\Domain\Entity\User;

interface UserListProviderInterface
{
    /**
     * @param ?Sort<UserSortField> $sort
     *
     * @return PaginatedResult<User>
     */
    public function search(
        UserSearchCriteria $criteria,
        Page $page,
        ?Sort $sort = null,
    ): PaginatedResult;
}
