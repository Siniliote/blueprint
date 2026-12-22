<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\User\Infrastructure\Persistence\Doctrine\Type\EmailType;
use App\User\Infrastructure\Persistence\Doctrine\Type\UserIdType;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineCustomTypesRegistrationTest extends KernelTestCase
{
    public function testCustomDbalTypesAreAutoRegistered(): void
    {
        self::bootKernel();

        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        $typeProvider = $connection->getConfiguration()->getTypeProvider();

        self::assertTrue($typeProvider->has(EmailType::NAME));
        self::assertInstanceOf(EmailType::class, $typeProvider->get(EmailType::NAME));

        self::assertTrue($typeProvider->has(UserIdType::NAME));
        self::assertInstanceOf(UserIdType::class, $typeProvider->get(UserIdType::NAME));
    }
}
