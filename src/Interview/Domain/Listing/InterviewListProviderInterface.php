<?php

declare(strict_types=1);

namespace App\Interview\Domain\Listing;

use App\Interview\Domain\Entity\Interview;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;

interface InterviewListProviderInterface
{
    /**
     * @param ?Sort<InterviewSortField> $sort
     *
     * @return PaginatedResult<Interview>
     */
    public function search(
        InterviewSearchCriteria $criteria,
        Page $page,
        ?Sort $sort = null,
    ): PaginatedResult;
}
