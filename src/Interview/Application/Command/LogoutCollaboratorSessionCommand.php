<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Shared\Application\Bus\Command;
use App\Shared\Domain\Security\AuthenticatedSubject;

/** @api */
final readonly class LogoutCollaboratorSessionCommand implements Command
{
    public function __construct(
        public AuthenticatedSubject $actor,
    ) {
    }
}
