<?php

declare(strict_types=1);

namespace App\Interview\Domain\Service;

use App\Interview\Domain\ValueObject\AccessTokenHash;

interface AccessTokenHasherInterface
{
    public function hash(
        #[\SensitiveParameter]
        string $plainToken,
    ): AccessTokenHash;
}
