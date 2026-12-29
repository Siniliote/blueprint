<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Listing;

use App\QuestionCatalog\Domain\Listing\QuestionListProviderInterface;
use App\QuestionCatalog\Domain\Listing\QuestionSearchCriteria;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineQuestionListProvider implements QuestionListProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function search(
        QuestionSearchCriteria $criteria,
        Page $page,
        ?Sort $sort = null,
    ): PaginatedResult {
        return QuestionQueryBuilder::create($this->entityManager)
            // 1. Mandatory & security perimeter filters first
            ->withLeadAccess($criteria->leadAccess)
            // 2. Optional client filters
            ->withSearchText($criteria->searchText)
            ->withRoleTarget($criteria->roleTarget)
            ->withThemeId($criteria->themeId)
            ->withStatus($criteria->status)
            ->withRequired($criteria->required)
            // 3. Whitelisted sorting & pagination (deterministic fallback displayOrder ASC, id ASC)
            ->sortedBy($sort)
            ->paginate($page);
    }
}
