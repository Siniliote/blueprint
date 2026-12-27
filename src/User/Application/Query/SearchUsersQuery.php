<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\Shared\Application\Bus\Query;
use App\Shared\Application\Pagination\PaginatedResponse;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\User\Application\DTO\UserListItemResponse;

/**
 * @implements Query<PaginatedResponse<UserListItemResponse>>
 */
final readonly class SearchUsersQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $subject,
        public ?string $searchText = null,
        public ?string $createdFrom = null,
        public ?string $createdTo = null,
        public int $page = 1,
        public int $limit = Page::DEFAULT_LIMIT,
        public ?string $sorting = null,
        public ?string $orderBy = null,
    ) {
    }
}
