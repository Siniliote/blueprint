<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Shared\Application\Bus\Command;
use App\Shared\Domain\Security\AuthenticatedSubject;

/** @api */
final readonly class CreateCollaboratorCommand implements Command
{
    public function __construct(
        public AuthenticatedSubject $actor,
        public string $id,
        public string $displayName,
        public string $profile,
    ) {
    }
}
