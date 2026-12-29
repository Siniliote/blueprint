<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Payload;

use App\QuestionCatalog\Domain\ValueObject\QuestionLabel;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateQuestionPayload
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Uuid]
        public string $themeId,
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Length(max: QuestionLabel::MAX_LENGTH, normalizer: 'mb_trim')]
        public string $label,
        #[Assert\NotBlank]
        #[Assert\Choice(callback: [RoleTarget::class, 'values'])]
        public string $roleTarget,
        public bool $required = false,
        #[Assert\GreaterThanOrEqual(0)]
        public int $displayOrder = 0,
    ) {
    }
}
