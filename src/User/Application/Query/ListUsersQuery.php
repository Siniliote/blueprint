<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\Shared\Application\Bus\Query;
use App\User\Application\DTO\UserView;

/**
 * @implements Query<list<UserView>>
 */
final readonly class ListUsersQuery implements Query
{
}
