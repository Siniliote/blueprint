<?php

declare(strict_types=1);

namespace App\User\UserInterface\Http\Payload;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\SortDirection;
use App\User\Domain\Listing\UserSortField;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchUserPayload
{
    public function __construct(
        #[Assert\Valid]
        public SearchUserQueryPayload $query = new SearchUserQueryPayload(),
        #[Assert\GreaterThanOrEqual(1)]
        public int $page = 1,
        #[Assert\Range(min: Page::MIN_LIMIT, max: Page::MAX_LIMIT)]
        public int $limit = Page::DEFAULT_LIMIT,
        #[Assert\Choice(callback: [UserSortField::class, 'values'])]
        public ?string $sorting = null,
        #[Assert\Choice(choices: [SortDirection::ASC->value, SortDirection::DESC->value])]
        public string $orderBy = SortDirection::ASC->value,
    ) {
    }
}
