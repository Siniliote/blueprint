<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\Shared\Application\Bus\Query;
use App\User\Application\DTO\UserView;

/**
 * @implements Query<UserView>
 */
final readonly class GetUserQuery implements Query
{
    public function __construct(
        public string $id,
    ) {
    }
}
