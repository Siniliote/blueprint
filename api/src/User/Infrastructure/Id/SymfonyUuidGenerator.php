<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Id;

use App\User\Domain\Service\IdGenerator;
use App\User\Domain\ValueObject\UserId;

final readonly class SymfonyUuidGenerator implements IdGenerator
{
    public function generate(): UserId
    {
        return UserId::generate();
    }
}
