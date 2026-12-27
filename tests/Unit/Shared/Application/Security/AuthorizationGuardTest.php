<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Security;

use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\PermissionStrategyInterface;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\ResourceContextInterface;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestResourceContext;
use PHPUnit\Framework\TestCase;

final class AuthorizationGuardTest extends TestCase
{
    public function testAssertGrantedSucceedsSilentlyWhenDecisionIsGranted(): void
    {
        $guard = new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
        ]));
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));

        $guard->assertGranted($subject, $permission);

        self::addToAssertionCount(1);
    }

    public function testAssertGrantedThrowsAccessDeniedExceptionWithDecisionWhenDenied(): void
    {
        $guard = new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
        ]));
        $permission = new Permission(TestPermissionNode::Order, Action::Delete);
        $subject = new AuthenticatedSubject('user@example.com', PermissionSet::empty());

        try {
            $guard->assertGranted($subject, $permission);
            self::fail('Expected AccessDeniedException.');
        } catch (AccessDeniedException $exception) {
            self::assertFalse($exception->decision->granted);
            self::assertSame(DecisionAxis::Rbac, $exception->decision->axis);
            self::assertSame('rbac.permission_missing', $exception->decision->reason);
            self::assertSame(['permission' => 'order:delete'], $exception->decision->context);
        }
    }

    public function testAssertGrantedOnSucceedsSilentlyWhenRbacAndScopeGrant(): void
    {
        $guard = new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            $this->createScopeStrategy(Decision::grant(DecisionAxis::Scope, 'scope.ok')),
        ]));
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        $guard->assertGrantedOn($subject, $permission, $resource);

        self::addToAssertionCount(1);
    }

    public function testAssertGrantedOnThrowsAccessDeniedExceptionWhenScopeStrategyDenies(): void
    {
        $scopeDeny = Decision::deny(DecisionAxis::Scope, 'scope.tenant_mismatch', ['tenant' => 'acme']);
        $guard = new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            $this->createScopeStrategy($scopeDeny),
        ]));
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        try {
            $guard->assertGrantedOn($subject, $permission, $resource);
            self::fail('Expected AccessDeniedException.');
        } catch (AccessDeniedException $exception) {
            self::assertSame($scopeDeny, $exception->decision);
        }
    }

    public function testAssertGrantedOnThrowsAccessDeniedExceptionWhenNoScopeStrategyApplies(): void
    {
        $guard = new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
        ]));
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        try {
            $guard->assertGrantedOn($subject, $permission, $resource);
            self::fail('Expected AccessDeniedException.');
        } catch (AccessDeniedException $exception) {
            self::assertFalse($exception->decision->granted);
            self::assertSame(DecisionAxis::Engine, $exception->decision->axis);
            self::assertSame('engine.no_scope_strategy', $exception->decision->reason);
        }
    }

    private function createScopeStrategy(Decision $decision): PermissionStrategyInterface
    {
        return new class($decision) implements PermissionStrategyInterface {
            public function __construct(private readonly Decision $decision)
            {
            }

            public function supports(?ResourceContextInterface $resource): bool
            {
                return $resource instanceof TestResourceContext;
            }

            public function evaluate(
                AuthenticatedSubject $subject,
                Permission $permission,
                ?ResourceContextInterface $resource,
            ): Decision {
                return $this->decision;
            }
        };
    }
}
