<?php

declare(strict_types=1);

namespace App\User\Application\Command;

use App\Shared\Application\Bus\Command;

final readonly class DeleteUserCommand implements Command
{
    public function __construct(
        public string $id,
    ) {
    }
}
