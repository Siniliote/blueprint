<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Listing;

use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;

final readonly class QuestionSearchCriteria
{
    public function __construct(
        public ?string $searchText = null,
        public ?RoleTarget $roleTarget = null,
        public ?ThemeId $themeId = null,
        public ?QuestionStatus $status = null,
        public ?bool $required = null,
        public bool $leadAccess = false,
    ) {
    }
}
