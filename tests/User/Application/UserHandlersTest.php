<?php

declare(strict_types=1);

namespace App\Tests\User\Application;

use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\CreateUserHandler;
use App\User\Application\Command\DeleteUserCommand;
use App\User\Application\Command\DeleteUserHandler;
use App\User\Application\Command\UpdateUserCommand;
use App\User\Application\Command\UpdateUserHandler;
use App\User\Application\Query\GetUserHandler;
use App\User\Application\Query\GetUserQuery;
use App\User\Application\Query\ListUsersHandler;
use App\User\Domain\Entity\User;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\Repository\UserRepository;
use App\User\Domain\Service\IdGenerator;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;

final class UserHandlersTest extends TestCase
{
    public function testFullCrudWithInMemoryRepository(): void
    {
        $repository = new class implements UserRepository {
            /** @var array<string, User> */
            private array $users = [];

            public function save(User $user): void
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

            public function findAll(): array
            {
                return array_values($this->users);
            }
        };

        $generatedId = '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';
        $idGenerator = new class($generatedId) implements IdGenerator {
            public function __construct(private readonly string $id)
            {
            }

            public function generate(): UserId
            {
                return UserId::fromString($this->id);
            }
        };

        $createHandler = new CreateUserHandler($repository, $idGenerator);
        $getHandler = new GetUserHandler($repository);
        $listHandler = new ListUsersHandler($repository);
        $updateHandler = new UpdateUserHandler($repository);
        $deleteHandler = new DeleteUserHandler($repository);

        $created = $createHandler(new CreateUserCommand('alice@example.com', 'Alice', 'Martin'));
        self::assertSame($generatedId, $created->id);
        self::assertSame('alice@example.com', $created->email);
        self::assertCount(1, $listHandler());

        $fetched = $getHandler(new GetUserQuery($generatedId));
        self::assertSame('Alice', $fetched->firstName);

        $updated = $updateHandler(new UpdateUserCommand($generatedId, 'alice2@example.com', 'Alicia', 'Martin'));
        self::assertSame('alice2@example.com', $updated->email);
        self::assertSame('Alicia', $updated->firstName);

        try {
            $createHandler(new CreateUserCommand('alice2@example.com', 'Other', 'User'));
            self::fail('Expected UserEmailAlreadyExistsException to be thrown.');
        } catch (UserEmailAlreadyExistsException) {
            // Expected
        }

        $deleteHandler(new DeleteUserCommand($generatedId));
        self::assertCount(0, $listHandler());

        $this->expectException(UserNotFoundException::class);
        $getHandler(new GetUserQuery($generatedId));
    }
}
