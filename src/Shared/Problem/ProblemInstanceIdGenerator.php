<?php

declare(strict_types=1);

namespace App\Shared\Problem;

use Symfony\Component\Uid\Uuid;

final readonly class ProblemInstanceIdGenerator
{
    public function generate(): string
    {
        return 'urn:uuid:'.Uuid::v7()->toRfc4122();
    }
}
