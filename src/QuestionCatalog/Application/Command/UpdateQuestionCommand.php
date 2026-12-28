<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Command;

use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\Shared\Application\Bus\Command;
use App\Shared\Domain\Security\AuthenticatedSubject;

final readonly class UpdateQuestionCommand implements Command
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $id,
        public string $themeId,
        public string $label,
        public RoleTarget $roleTarget,
        public bool $required,
        public int $displayOrder,
    ) {
    }
}
