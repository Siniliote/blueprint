<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Payload;

use App\QuestionCatalog\Domain\ValueObject\ThemeName;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateQuestionThemePayload
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'mb_trim')]
        #[Assert\Length(max: ThemeName::MAX_LENGTH, normalizer: 'mb_trim')]
        public string $name,
        #[Assert\GreaterThanOrEqual(0)]
        public int $displayOrder = 0,
    ) {
    }
}
