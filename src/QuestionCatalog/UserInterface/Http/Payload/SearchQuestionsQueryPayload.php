<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Payload;

use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchQuestionsQueryPayload
{
    public function __construct(
        #[Assert\Length(max: 200)]
        public ?string $searchText = null,
        #[Assert\Choice(callback: [RoleTarget::class, 'values'])]
        public ?string $roleTarget = null,
        #[Assert\NotBlank(allowNull: true, normalizer: 'mb_trim')]
        #[Assert\Uuid]
        public ?string $themeId = null,
        #[Assert\Choice(callback: [QuestionStatus::class, 'values'])]
        public ?string $status = null,
        public ?bool $required = null,
    ) {
    }
}
