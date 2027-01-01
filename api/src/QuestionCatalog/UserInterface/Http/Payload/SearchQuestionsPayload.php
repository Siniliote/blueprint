<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Payload;

use App\QuestionCatalog\Domain\Listing\QuestionSortField;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\SortDirection;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchQuestionsPayload
{
    public function __construct(
        #[Assert\Valid]
        public SearchQuestionsQueryPayload $query = new SearchQuestionsQueryPayload(),
        #[Assert\GreaterThanOrEqual(1)]
        public int $page = 1,
        #[Assert\Range(min: Page::MIN_LIMIT, max: Page::MAX_LIMIT)]
        public int $limit = Page::DEFAULT_LIMIT,
        #[Assert\Choice(callback: [QuestionSortField::class, 'values'])]
        public ?string $sorting = null,
        #[Assert\Choice(callback: [SortDirection::class, 'values'])]
        public string $orderBy = SortDirection::ASC->value,
    ) {
    }
}
