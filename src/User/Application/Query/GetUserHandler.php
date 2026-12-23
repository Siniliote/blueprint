<?php

declare(strict_types=1);

namespace App\User\Application\Query;

use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\User\Application\DTO\UserView;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\ValueObject\UserId;

#[AsQueryHandler]
final readonly class GetUserHandler
{
    public function __construct(
        private UserFinderInterface $userFinder,
    ) {
    }

    public function __invoke(GetUserQuery $query): UserView
    {
        $userId = UserId::fromString($query->id);
        $user = $this->userFinder->findById($userId);

        if (null === $user) {
            throw UserNotFoundException::withId($userId);
        }

        return $user;
    }
}
