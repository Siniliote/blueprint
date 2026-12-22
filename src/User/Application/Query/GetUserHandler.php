<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\User\Application\DTO\UserView;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserId;

final readonly class GetUserHandler
{
    public function __construct(
        private UserRepository $userRepository,
    ) {
    }

    public function __invoke(GetUserQuery $query): UserView
    {
        $userId = UserId::fromString($query->id);
        $user = $this->userRepository->findById($userId);

        if (null === $user) {
            throw UserNotFoundException::withId($userId);
        }

        return UserView::fromEntity($user);
    }
}
