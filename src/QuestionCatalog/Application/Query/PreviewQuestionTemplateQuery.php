<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Query;

use App\QuestionCatalog\Application\DTO\RoleTemplatePreviewResponse;
use App\Shared\Application\Bus\Query;
use App\Shared\Domain\Security\AuthenticatedSubject;

/**
 * @implements Query<RoleTemplatePreviewResponse>
 */
final readonly class PreviewQuestionTemplateQuery implements Query
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $profile,
    ) {
    }
}
