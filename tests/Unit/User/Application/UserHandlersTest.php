<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Application;

use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\CreateUserHandler;
use App\User\Application\Command\DeleteUserCommand;
use App\User\Application\Command\DeleteUserHandler;
use App\User\Application\Command\UpdateUserCommand;
use App\User\Application\Command\UpdateUserHandler;
use App\User\Application\DTO\UserView;
use App\User\Application\Query\GetUserHandler;
use App\User\Application\Query\GetUserQuery;
use App\User\Application\Query\ListUsersHandler;
use App\User\Application\Query\ListUsersQuery;
use App\User\Application\Query\UserFinderInterface;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\InvalidUserIdException;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class UserHandlersTest extends TestCase
{
    public function testFullCqrsCrudWithInMemoryStores(): void
    {
        /** @var array<string, User> $users */
        $users = [];

        $repository = new class($users) implements UserRepository {
            /**
             * @param array<string, User> $users
             */
            public function __construct(private array &$users)
            {
            }

            public function add(User $user): void
            {
                $this->users[$user->id()->toString()] = $user;
            }

            public function remove(User $user): void
            {
                unset($this->users[$user->id()->toString()]);
            }

            public function findById(UserId $id): ?User
            {
                return $this->users[$id->toString()] ?? null;
            }

            public function findByEmail(Email $email): ?User
            {
                foreach ($this->users as $user) {
                    if ($user->email()->equals($email)) {
                        return $user;
                    }
                }

                return null;
            }
        };

        $finder = new class($users) implements UserFinderInterface {
            /**
             * @param array<string, User> $users
             */
            public function __construct(private array &$users)
            {
            }

            public function findById(UserId $id): ?UserView
            {
                $user = $this->users[$id->toString()] ?? null;

                return null !== $user ? self::toView($user) : null;
            }

            public function findAll(): array
            {
                return array_values(array_map(
                    self::toView(...),
                    $this->users,
                ));
            }

            private static function toView(User $user): UserView
            {
                return new UserView(
                    id: $user->id()->toString(),
                    email: $user->email()->toString(),
                    firstName: $user->firstName(),
                    lastName: $user->lastName(),
                    createdAt: $user->createdAt()->format(\DateTimeInterface::ATOM),
                    updatedAt: $user->updatedAt()->format(\DateTimeInterface::ATOM),
                );
            }
        };

        $clock = new MockClock('2026-01-01T10:00:00+00:00');
        $userId = UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a');

        $createHandler = new CreateUserHandler($repository, $clock);
        $getHandler = new GetUserHandler($finder);
        $listHandler = new ListUsersHandler($finder);
        $updateHandler = new UpdateUserHandler($repository, $clock);
        $deleteHandler = new DeleteUserHandler($repository, $clock);

        $createHandler(new CreateUserCommand($userId->toString(), 'alice@example.com', 'Alice', 'Martin'));
        self::assertCount(1, $listHandler(new ListUsersQuery()));

        $fetched = $getHandler(new GetUserQuery($userId->toString()));
        self::assertSame('Alice', $fetched->firstName);

        $updateHandler(new UpdateUserCommand($userId->toString(), 'alice2@example.com', 'Alicia', 'Martin'));
        $updated = $getHandler(new GetUserQuery($userId->toString()));
        self::assertSame('alice2@example.com', $updated->email);
        self::assertSame('Alicia', $updated->firstName);

        try {
            $createHandler(new CreateUserCommand(UserId::generate()->toString(), 'alice2@example.com', 'Other', 'User'));
            self::fail('Expected UserEmailAlreadyExistsException to be thrown.');
        } catch (UserEmailAlreadyExistsException) {
            // Expected
        }

        $deleteHandler(new DeleteUserCommand($userId->toString()));
        self::assertCount(0, $listHandler(new ListUsersQuery()));

        $this->expectException(UserNotFoundException::class);
        $getHandler(new GetUserQuery($userId->toString()));
    }

    public function testUpdateAndDeleteHandlerErrorCasesAndSameEmailUpdate(): void
    {
        /** @var array<string, User> $users */
        $users = [];

        $repository = new class($users) implements UserRepository {
            /**
             * @param array<string, User> $users
             */
            public function __construct(private array &$users)
            {
            }

            public function add(User $user): void
            {
                $this->users[$user->id()->toString()] = $user;
            }

            public function remove(User $user): void
            {
                unset($this->users[$user->id()->toString()]);
            }

            public function findById(UserId $id): ?User
            {
                return $this->users[$id->toString()] ?? null;
            }

            public function findByEmail(Email $email): ?User
            {
                foreach ($this->users as $user) {
                    if ($user->email()->equals($email)) {
                        return $user;
                    }
                }

                return null;
            }
        };

        $clock = new MockClock('2026-01-01T10:00:00+00:00');
        $createHandler = new CreateUserHandler($repository, $clock);
        $updateHandler = new UpdateUserHandler($repository, $clock);
        $deleteHandler = new DeleteUserHandler($repository, $clock);

        $aliceId = UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a');
        $bobId = UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5b');
        $missingId = UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5c');

        $createHandler(new CreateUserCommand($aliceId->toString(), 'alice@example.com', 'Alice', 'Martin'));
        $createHandler(new CreateUserCommand($bobId->toString(), 'bob@example.com', 'Bob', 'Dupont'));

        // Updating a user while keeping their own email must succeed (no false 409)
        $updateHandler(new UpdateUserCommand($aliceId->toString(), 'ALICE@example.com', 'Alicia', 'Martin'));
        $updatedAlice = $repository->findById($aliceId);
        self::assertNotNull($updatedAlice);
        self::assertSame('Alicia', $updatedAlice->firstName());

        // Updating a user with another user's email must throw UserEmailAlreadyExistsException
        try {
            $updateHandler(new UpdateUserCommand($aliceId->toString(), 'bob@example.com', 'Alicia', 'Martin'));
            self::fail('Expected UserEmailAlreadyExistsException to be thrown.');
        } catch (UserEmailAlreadyExistsException) {
            // Expected
        }

        // Updating a non-existent user must throw UserNotFoundException
        try {
            $updateHandler(new UpdateUserCommand($missingId->toString(), 'ghost@example.com', 'Ghost', 'User'));
            self::fail('Expected UserNotFoundException to be thrown.');
        } catch (UserNotFoundException) {
            // Expected
        }

        // Updating with an invalid UUID must throw InvalidUserIdException
        try {
            $updateHandler(new UpdateUserCommand('not-a-uuid', 'alice@example.com', 'Alice', 'Martin'));
            self::fail('Expected InvalidUserIdException to be thrown.');
        } catch (InvalidUserIdException) {
            // Expected
        }

        // Deleting a non-existent user must throw UserNotFoundException
        try {
            $deleteHandler(new DeleteUserCommand($missingId->toString()));
            self::fail('Expected UserNotFoundException to be thrown.');
        } catch (UserNotFoundException) {
            // Expected
        }

        // Deleting with an invalid UUID must throw InvalidUserIdException
        $this->expectException(InvalidUserIdException::class);
        $deleteHandler(new DeleteUserCommand('not-a-uuid'));
    }
}
