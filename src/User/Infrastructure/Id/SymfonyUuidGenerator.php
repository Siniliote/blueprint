<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Id;

use App\User\Domain\Service\IdGenerator;
use App\User\Domain\ValueObject\UserId;
use Symfony\Component\Uid\Uuid;

final readonly class SymfonyUuidGenerator implements IdGenerator
{
    public function generate(): UserId
    {
        return UserId::fromString(Uuid::v7()->toRfc4122());
    }
}
