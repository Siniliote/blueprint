<?php

declare(strict_types=1);

namespace App\Tests\User\Application;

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

                return null !== $user ? UserView::fromEntity($user) : null;
            }

            public function findAll(): array
            {
                return array_values(array_map(
                    static fn (User $user): UserView => UserView::fromEntity($user),
                    $this->users,
                ));
            }
        };

        $clock = new MockClock('2026-01-01T10:00:00+00:00');
        $userId = UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a');

        $createHandler = new CreateUserHandler($repository, $clock);
        $getHandler = new GetUserHandler($finder);
        $listHandler = new ListUsersHandler($finder);
        $updateHandler = new UpdateUserHandler($repository, $clock);
        $deleteHandler = new DeleteUserHandler($repository, $clock);

        $createHandler(new CreateUserCommand($userId, 'alice@example.com', 'Alice', 'Martin'));
        self::assertCount(1, $listHandler(new ListUsersQuery()));

        $fetched = $getHandler(new GetUserQuery($userId->toString()));
        self::assertSame('Alice', $fetched->firstName);

        $updateHandler(new UpdateUserCommand($userId->toString(), 'alice2@example.com', 'Alicia', 'Martin'));
        $updated = $getHandler(new GetUserQuery($userId->toString()));
        self::assertSame('alice2@example.com', $updated->email);
        self::assertSame('Alicia', $updated->firstName);

        try {
            $createHandler(new CreateUserCommand(UserId::generate(), 'alice2@example.com', 'Other', 'User'));
            self::fail('Expected UserEmailAlreadyExistsException to be thrown.');
        } catch (UserEmailAlreadyExistsException) {
            // Expected
        }

        $deleteHandler(new DeleteUserCommand($userId->toString()));
        self::assertCount(0, $listHandler(new ListUsersQuery()));

        $this->expectException(UserNotFoundException::class);
        $getHandler(new GetUserQuery($userId->toString()));
    }
}
