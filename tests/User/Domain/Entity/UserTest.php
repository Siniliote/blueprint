<?php

declare(strict_types=1);

namespace App\Tests\User\Domain\Entity;

use App\User\Domain\Entity\User;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testRegisterAndUpdateProfile(): void
    {
        $id = UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a');
        $createdAt = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        $updatedAt = new \DateTimeImmutable('2026-01-02T12:00:00+00:00');

        $user = User::register(
            id: $id,
            email: Email::fromString('alice@example.com'),
            firstName: ' Alice ',
            lastName: ' Martin ',
            now: $createdAt,
        );

        self::assertTrue($id->equals($user->id()));
        self::assertSame('alice@example.com', $user->email()->toString());
        self::assertSame('Alice', $user->firstName());
        self::assertSame('Martin', $user->lastName());
        self::assertSame($createdAt, $user->createdAt());
        self::assertSame($createdAt, $user->updatedAt());

        $user->updateProfile(
            email: Email::fromString('alice.new@example.com'),
            firstName: 'Alicia',
            lastName: 'Dupont',
            now: $updatedAt,
        );

        self::assertSame('alice.new@example.com', $user->email()->toString());
        self::assertSame('Alicia', $user->firstName());
        self::assertSame('Dupont', $user->lastName());
        self::assertSame($createdAt, $user->createdAt());
        self::assertSame($updatedAt, $user->updatedAt());
    }
}
