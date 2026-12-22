<?php

declare(strict_types=1);

namespace App\User\Application\Command;

use App\User\Application\DTO\UserView;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;

final readonly class UpdateUserHandler
{
    public function __construct(
        private UserRepository $userRepository,
    ) {
    }

    public function __invoke(UpdateUserCommand $command): UserView
    {
        $userId = UserId::fromString($command->id);
        $user = $this->userRepository->findById($userId);

        if (null === $user) {
            throw UserNotFoundException::withId($userId);
        }

        $email = Email::fromString($command->email);

        if (!$user->email()->equals($email)) {
            $existing = $this->userRepository->findByEmail($email);

            if (null !== $existing && !$existing->id()->equals($userId)) {
                throw UserEmailAlreadyExistsException::withEmail($email);
            }
        }

        $user->updateProfile($email, $command->firstName, $command->lastName);
        $this->userRepository->save($user);

        return UserView::fromEntity($user);
    }
}
