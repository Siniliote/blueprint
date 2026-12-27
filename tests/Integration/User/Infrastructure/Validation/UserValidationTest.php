<?php

declare(strict_types=1);

namespace App\Tests\Integration\User\Infrastructure\Validation;

use App\Shared\Application\Bus\CommandBusInterface;
use App\User\Application\Command\CreateUserCommand;
use App\User\Application\Command\UpdateUserCommand;
use App\User\Domain\Entity\User;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class UserValidationTest extends KernelTestCase
{
    public function testExtendsValidationForValidatesUserEntity(): void
    {
        self::bootKernel();

        $validator = self::getContainer()->get(ValidatorInterface::class);

        $now = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $validUser = User::register(UserId::generate(), Email::fromString('alice@example.com'), 'Alice', 'Martin', $now);
        self::assertCount(0, $validator->validate($validUser));

        $invalidUser = User::register(UserId::generate(), Email::fromString('alice@example.com'), '', str_repeat('a', 101), $now);
        $violations = $validator->validate($invalidUser);

        self::assertCount(2, $violations);
        self::assertSame('firstName', $violations->get(0)->getPropertyPath());
        self::assertSame('lastName', $violations->get(1)->getPropertyPath());
    }

    public function testEntityValidationListenerRejectsInvalidUserOnCommandBus(): void
    {
        self::bootKernel();

        $commandBus = self::getContainer()->get(CommandBusInterface::class);

        $this->expectException(ValidationFailedException::class);
        $commandBus->dispatch(new CreateUserCommand(UserId::generate()->toString(), 'bob@example.com', '', 'Martin'));
    }

    public function testEntityValidationListenerRejectsInvalidUserOnUpdate(): void
    {
        self::bootKernel();

        $commandBus = self::getContainer()->get(CommandBusInterface::class);
        $userId = UserId::generate();

        $commandBus->dispatch(new CreateUserCommand($userId->toString(), 'carol@example.com', 'Carol', 'Dupont'));

        try {
            $commandBus->dispatch(new UpdateUserCommand($userId->toString(), 'carol@example.com', '', str_repeat('a', 101)));
            self::fail('Expected ValidationFailedException to be thrown on preUpdate.');
        } catch (ValidationFailedException $exception) {
            $violations = $exception->getViolations();
            self::assertCount(2, $violations);
            self::assertSame('firstName', $violations->get(0)->getPropertyPath());
            self::assertSame('lastName', $violations->get(1)->getPropertyPath());
        }
    }
}
