<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\User\Application\DTO\UserView;

#[AsQueryHandler]
final readonly class ListUsersHandler
{
    public function __construct(
        private UserFinderInterface $userFinder,
    ) {
    }

    /**
     * @return list<UserView>
     */
    public function __invoke(ListUsersQuery $query): array
    {
        return $this->userFinder->findAll();
    }
}
