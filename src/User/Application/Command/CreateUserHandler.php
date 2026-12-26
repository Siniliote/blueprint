<?php

declare(strict_types=1);

namespace App\User\Application\Command;

use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\Email;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateUserHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateUserCommand $command): void
    {
        $email = Email::fromString($command->email);

        if (null !== $this->userRepository->findByEmail($email)) {
            throw UserEmailAlreadyExistsException::withEmail($email);
        }

        $user = User::register(
            id: $command->id,
            email: $email,
            firstName: $command->firstName,
            lastName: $command->lastName,
            now: $this->clock->now(),
        );

        $this->userRepository->add($user);
    }
}
