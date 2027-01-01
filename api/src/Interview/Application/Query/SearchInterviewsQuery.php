<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewListItemResponse;
use App\Shared\Application\Bus\Query;
use App\Shared\Application\Pagination\PaginatedResponse;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @api
 *
 * @implements Query<PaginatedResponse<InterviewListItemResponse>>
 */
final readonly class SearchInterviewsQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public ?string $collaboratorId = null,
        public ?string $profile = null,
        public ?string $period = null,
        public ?string $status = null,
        public ?string $accessStatus = null,
        public int $page = 1,
        public int $limit = Page::DEFAULT_LIMIT,
        public ?string $sorting = null,
        public ?string $orderBy = null,
    ) {
    }
}
