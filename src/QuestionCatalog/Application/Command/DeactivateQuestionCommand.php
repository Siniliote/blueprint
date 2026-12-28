<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Application\Command;

use App\Shared\Application\Bus\Command;
use App\Shared\Domain\Security\AuthenticatedSubject;

final readonly class DeactivateQuestionCommand implements Command
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $id,
    ) {
    }
}
