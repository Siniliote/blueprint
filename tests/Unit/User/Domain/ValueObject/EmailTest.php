<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Domain\ValueObject;

use App\User\Domain\Exception\InvalidEmailException;
use App\User\Domain\ValueObject\Email;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function testItNormalizesAndValidatesEmail(): void
    {
        $email = Email::fromString('  Alice@Example.COM  ');

        self::assertSame('alice@example.com', $email->toString());
        self::assertSame('alice@example.com', (string) $email);
        self::assertTrue($email->equals(Email::fromString('alice@example.com')));
        self::assertFalse($email->equals(Email::fromString('bob@example.com')));
    }

    public function testSmartConstructorReturnsResult(): void
    {
        $success = Email::create('  Bob@Example.COM ');
        self::assertTrue($success->isSuccess());
        self::assertSame('bob@example.com', $success->value()->toString());

        $failure = Email::create('not-an-email');
        self::assertTrue($failure->isFailure());
        self::assertInstanceOf(InvalidEmailException::class, $failure->error());
    }

    public function testItRejectsInvalidEmail(): void
    {
        $this->expectException(InvalidEmailException::class);

        Email::fromString('not-an-email');
    }
}
