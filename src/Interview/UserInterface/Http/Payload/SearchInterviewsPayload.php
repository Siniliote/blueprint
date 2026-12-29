<?php

declare(strict_types=1);

namespace App\Interview\UserInterface\Http\Payload;

use App\Interview\Domain\Listing\InterviewSortField;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\SortDirection;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchInterviewsPayload
{
    public function __construct(
        #[Assert\Valid]
        public SearchInterviewsQueryPayload $query = new SearchInterviewsQueryPayload(),
        #[Assert\GreaterThanOrEqual(1)]
        public int $page = 1,
        #[Assert\Range(min: Page::MIN_LIMIT, max: Page::MAX_LIMIT)]
        public int $limit = Page::DEFAULT_LIMIT,
        #[Assert\Choice(callback: [InterviewSortField::class, 'values'])]
        public ?string $sorting = null,
        #[Assert\Choice(callback: [SortDirection::class, 'values'])]
        public string $orderBy = SortDirection::ASC->value,
    ) {
    }
}
