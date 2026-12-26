<?php

declare(strict_types=1);

namespace App\User\Application\Command;

use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\UserId;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class DeleteUserHandler
{
    public function __construct(
        private UserRepository $userRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(DeleteUserCommand $command): void
    {
        $userId = UserId::fromString($command->id);
        $user = $this->userRepository->findById($userId);

        if (null === $user) {
            throw UserNotFoundException::withId($userId);
        }

        $user->markAsDeleted($this->clock->now());
        $this->userRepository->remove($user);
    }
}
