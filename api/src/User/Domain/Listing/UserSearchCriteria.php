<?php

declare(strict_types=1);

namespace App\User\Domain\Listing;

final readonly class UserSearchCriteria
{
    public function __construct(
        public ?string $searchText = null,
        public ?\DateTimeImmutable $createdFrom = null,
        public ?\DateTimeImmutable $createdTo = null,
        public ?string $allowedEmailDomain = null,
    ) {
    }
}
