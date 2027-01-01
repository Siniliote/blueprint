<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionListItemResponse;
use App\Shared\Application\Bus\Query;
use App\Shared\Application\Pagination\PaginatedResponse;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @implements Query<PaginatedResponse<QuestionListItemResponse>>
 */
final readonly class SearchQuestionsQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public ?string $searchText = null,
        public ?string $roleTarget = null,
        public ?string $themeId = null,
        public ?string $status = null,
        public ?bool $required = null,
        public int $page = 1,
        public int $limit = Page::DEFAULT_LIMIT,
        public ?string $sorting = null,
        public ?string $orderBy = null,
    ) {
    }
}
