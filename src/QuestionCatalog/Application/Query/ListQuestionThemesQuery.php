<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\QuestionCatalog\Domain\ValueObject\ThemeStatus;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @implements Query<list<QuestionThemeView>>
 */
final readonly class ListQuestionThemesQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public ?ThemeStatus $status = null,
    ) {
    }
}
