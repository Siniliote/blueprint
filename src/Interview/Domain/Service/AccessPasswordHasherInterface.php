<?php

declare(strict_types=1);

namespace App\Interview\Domain\Service;

use App\Interview\Domain\ValueObject\AccessPassword;

interface AccessPasswordHasherInterface
{
    public function hash(AccessPassword $password): string;
}
