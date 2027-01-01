<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TenantSecurityScope;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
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
        self::assertTrue($subject->permissions->isEmpty());
        self::assertTrue($subject->scopes->isEmpty());
    }

    public function testItDeduplicatesRolesAndCarriesPermissionsAndScopes(): void
    {
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $tenantScope = new TenantSecurityScope('acme');

        $user = new SecurityUser(
            identifier: 'tenant@acme.test',
            roles: ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_USER'],
            permissions: new PermissionSet($permission),
            scopes: new SecurityScopes($tenantScope),
        );

        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());

        $subject = $user->toAuthenticatedSubject();
        self::assertSame('tenant@acme.test', $subject->identifier);
        self::assertTrue($subject->permissions->has($permission));
        self::assertSame($tenantScope, $subject->scopes->get(TenantSecurityScope::class));
    }

    public function testItRejectsWhitespaceIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SecurityUser('   ');
    }

    public function testAuthenticatedSubjectRejectsWhitespaceIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AuthenticatedSubject('   ');
    }
}
