<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\User\Application\DTO\UserView;
use App\User\Domain\ValueObject\UserId;

interface UserFinderInterface
{
    public function findById(UserId $id): ?UserView;

    /**
     * @return list<UserView>
     */
    public function findAll(): array;
}
