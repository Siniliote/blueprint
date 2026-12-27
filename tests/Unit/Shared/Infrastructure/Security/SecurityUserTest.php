<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Infrastructure\Security\SecurityUser;
use PHPUnit\Framework\TestCase;

final class SecurityUserTest extends TestCase
{
    public function testItConvertsToAuthenticatedSubjectWithDefaults(): void
    {
        $user = new SecurityUser('admin@example.com');

        self::assertSame('admin@example.com', $user->getUserIdentifier());
        self::assertSame(['ROLE_USER'], $user->getRoles());

        $subject = $user->toAuthenticatedSubject();
        self::assertSame('admin@example.com', $subject->identifier);
        self::assertNull($subject->allowedEmailDomain);
    }

    public function testItDeduplicatesRolesAndCarriesAllowedEmailDomain(): void
    {
        $user = new SecurityUser(
            identifier: 'tenant@acme.test',
            roles: ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_USER'],
            allowedEmailDomain: 'acme.test',
        );

        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());

        $subject = $user->toAuthenticatedSubject();
        self::assertSame('tenant@acme.test', $subject->identifier);
        self::assertSame('acme.test', $subject->allowedEmailDomain);
    }

    public function testItRejectsWhitespaceIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SecurityUser('   ');
    }

    public function testItRejectsWhitespaceAllowedEmailDomain(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SecurityUser('admin@example.com', ['ROLE_USER'], '   ');
    }

    public function testAuthenticatedSubjectRejectsWhitespaceIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AuthenticatedSubject('   ');
    }

    public function testAuthenticatedSubjectRejectsWhitespaceAllowedEmailDomain(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AuthenticatedSubject('admin@example.com', '   ');
    }
}
