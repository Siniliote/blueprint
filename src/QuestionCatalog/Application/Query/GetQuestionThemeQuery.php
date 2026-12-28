<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\QuestionThemeView;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @implements Query<QuestionThemeView>
 */
final readonly class GetQuestionThemeQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $id,
    ) {
    }
}
