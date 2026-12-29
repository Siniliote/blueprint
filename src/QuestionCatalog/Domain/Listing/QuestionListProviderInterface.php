<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Listing;

use App\QuestionCatalog\Domain\Entity\Question;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;

interface QuestionListProviderInterface
{
    /**
     * @param ?Sort<QuestionSortField> $sort
     *
     * @return PaginatedResult<Question>
     */
    public function search(
        QuestionSearchCriteria $criteria,
        Page $page,
        ?Sort $sort = null,
    ): PaginatedResult;
}
