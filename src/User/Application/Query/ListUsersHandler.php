<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\User\Application\DTO\UserView;
use App\User\Domain\Entity\User;
use App\User\Domain\Repository\UserRepository;

final readonly class ListUsersHandler
{
    public function __construct(
        private UserRepository $userRepository,
    ) {
    }

    /**
     * @return list<UserView>
     */
    public function __invoke(): array
    {
        return array_map(
            static fn (User $user): UserView => UserView::fromEntity($user),
            $this->userRepository->findAll(),
        );
    }
}
