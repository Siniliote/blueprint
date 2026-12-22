<?php

declare(strict_types=1);

namespace App\User\Application\Command;

use App\User\Application\DTO\UserView;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\Service\IdGenerator;
use App\User\Domain\ValueObject\Email;

final readonly class CreateUserHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private IdGenerator $idGenerator,
    ) {
    }

    public function __invoke(CreateUserCommand $command): UserView
    {
        $email = Email::fromString($command->email);

        if (null !== $this->userRepository->findByEmail($email)) {
            throw UserEmailAlreadyExistsException::withEmail($email);
        }

        $user = User::register(
            id: $this->idGenerator->generate(),
            email: $email,
            firstName: $command->firstName,
            lastName: $command->lastName,
        );

        $this->userRepository->save($user);

        return UserView::fromEntity($user);
    }
}
