<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Persistence\Doctrine\Listing;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use App\User\Domain\Listing\UserListProviderInterface;
use App\User\Domain\Listing\UserSearchCriteria;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineUserListProvider implements UserListProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function search(
        UserSearchCriteria $criteria,
        Page $page,
        ?Sort $sort = null,
    ): PaginatedResult {
        return UserQueryBuilder::create($this->entityManager)
            // 1. Mandatory & security perimeter filters first
            ->withAllowedEmailDomain($criteria->allowedEmailDomain)
            // 2. Optional client filters
            ->withSearchText($criteria->searchText)
            ->createdFrom($criteria->createdFrom)
            ->createdTo($criteria->createdTo)
            // 3. Whitelisted sorting & pagination (no to-many joins in paginated SELECT)
            ->sortedBy($sort)
            ->paginate($page);
    }
}
