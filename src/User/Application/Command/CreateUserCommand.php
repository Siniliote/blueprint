<?php

declare(strict_types=1);

namespace App\User\Application\Command;

use App\Shared\Application\Bus\Command;
use App\User\Domain\ValueObject\UserId;

final readonly class CreateUserCommand implements Command
{
    public function __construct(
        public UserId $id,
        public string $email,
        public string $firstName,
        public string $lastName,
    ) {
    }
}
