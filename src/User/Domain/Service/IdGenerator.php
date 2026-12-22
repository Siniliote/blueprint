<?php

declare(strict_types=1);

namespace App\User\Domain\Service;

use App\User\Domain\ValueObject\UserId;

interface IdGenerator
{
    public function generate(): UserId;
}
