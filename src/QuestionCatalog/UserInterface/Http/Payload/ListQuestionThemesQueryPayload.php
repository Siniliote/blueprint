<?php

declare(strict_types=1);

namespace App\QuestionCatalog\UserInterface\Http\Payload;

use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ListQuestionThemesQueryPayload
{
    public function __construct(
        #[Assert\Choice(callback: [ThemeStatus::class, 'values'])]
        public ?string $status = null,
    ) {
    }
}
