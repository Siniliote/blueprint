<?php

declare(strict_types=1);

namespace App\Tests\User\Infrastructure\Validation;

use App\Shared\Application\Bus\CommandBusInterface;
use App\User\Application\Command\CreateUserCommand;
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

        /** @var ValidatorInterface $validator */
        $validator = self::getContainer()->get(ValidatorInterface::class);

        $validUser = User::register(UserId::generate(), Email::fromString('alice@example.com'), 'Alice', 'Martin');
        self::assertCount(0, $validator->validate($validUser));

        $invalidUser = User::register(UserId::generate(), Email::fromString('alice@example.com'), '', str_repeat('a', 101));
        $violations = $validator->validate($invalidUser);

        self::assertCount(2, $violations);
        self::assertSame('firstName', $violations->get(0)->getPropertyPath());
        self::assertSame('lastName', $violations->get(1)->getPropertyPath());
    }

    public function testEntityValidationListenerRejectsInvalidUserOnCommandBus(): void
    {
        self::bootKernel();

        /** @var CommandBusInterface $commandBus */
        $commandBus = self::getContainer()->get(CommandBusInterface::class);

        $this->expectException(ValidationFailedException::class);
        $commandBus->dispatch(new CreateUserCommand(UserId::generate(), 'bob@example.com', '', 'Martin'));
    }
}
