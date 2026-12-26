<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Bus;

use App\Shared\Application\Bus\AsyncCommand;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\DeleteUserCommand;
use App\User\Application\Command\UpdateUserCommand;
use App\User\Application\Query\GetUserQuery;
use App\User\Domain\Event\UserProfileWasUpdated;
use App\User\Domain\Event\UserWasDeleted;
use App\User\Domain\Event\UserWasRegistered;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\ValueObject\UserId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class BusWiringTest extends KernelTestCase
{
    public function testCommandQueryAndDomainEventsWiring(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        /** @var CommandBusInterface $commandBus */
        $commandBus = $container->get(CommandBusInterface::class);
        /** @var QueryBusInterface $queryBus */
        $queryBus = $container->get(QueryBusInterface::class);
        /** @var InMemoryTransport $asyncTransport */
        $asyncTransport = $container->get('messenger.transport.async');
        $asyncTransport->reset();

        $userId = UserId::generate();

        // Create dispatches UserWasRegistered to async transport
        $commandBus->dispatch(new CreateUserCommand($userId, 'wiring@example.com', 'Wire', 'Test'));
        $view = $queryBus->ask(new GetUserQuery($userId->toString()));
        self::assertSame('wiring@example.com', $view->email);

        $sent = $asyncTransport->getSent();
        self::assertCount(1, $sent);
        self::assertInstanceOf(UserWasRegistered::class, $sent[0]->getMessage());

        // Failed command does not dispatch any event
        try {
            $commandBus->dispatch(new CreateUserCommand(UserId::generate(), 'wiring@example.com', 'Dup', 'User'));
            self::fail('Expected UserEmailAlreadyExistsException.');
        } catch (UserEmailAlreadyExistsException) {
            // Expected
        }
        self::assertCount(1, $asyncTransport->getSent());

        // Update dispatches UserProfileWasUpdated
        $commandBus->dispatch(new UpdateUserCommand($userId->toString(), 'wiring2@example.com', 'Wire2', 'Test'));
        self::assertCount(2, $asyncTransport->getSent());
        self::assertInstanceOf(UserProfileWasUpdated::class, $asyncTransport->getSent()[1]->getMessage());

        // Delete dispatches UserWasDeleted
        $commandBus->dispatch(new DeleteUserCommand($userId->toString()));
        self::assertCount(3, $asyncTransport->getSent());
        self::assertInstanceOf(UserWasDeleted::class, $asyncTransport->getSent()[2]->getMessage());

        // AsyncCommand is routed ONLY to async transport (never executed synchronously)
        $asyncCommand = new class implements AsyncCommand {};
        $commandBus->dispatch($asyncCommand);
        self::assertCount(4, $asyncTransport->getSent());
        self::assertSame($asyncCommand, $asyncTransport->getSent()[3]->getMessage());
    }
}
