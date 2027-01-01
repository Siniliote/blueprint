<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\SecurityScopes;
use App\Tests\Unit\Shared\Domain\Security\Fixture\RegionSecurityScope;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TenantSecurityScope;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestResourceContext;
use PHPUnit\Framework\TestCase;

final class PermissionPrimitivesTest extends TestCase
{
    public function testPermissionBuildsKeyAndComparesEquality(): void
    {
        $readOrder = new Permission(TestPermissionNode::Order, Action::Read);
        $sameReadOrder = new Permission(TestPermissionNode::Order, Action::Read);
        $createOrder = new Permission(TestPermissionNode::Order, Action::Create);
        $readInvoice = new Permission(TestPermissionNode::Invoice, Action::Read);

        self::assertSame('order:read', $readOrder->key());
        self::assertTrue($readOrder->equals($sameReadOrder));
        self::assertFalse($readOrder->equals($createOrder));
        self::assertFalse($readOrder->equals($readInvoice));
    }

    public function testPermissionSetStoresDeduplicatesAndQueriesPermissions(): void
    {
        $empty = PermissionSet::empty();
        self::assertTrue($empty->isEmpty());
        self::assertSame([], $empty->all());

        $readOrder = new Permission(TestPermissionNode::Order, Action::Read);
        $createOrder = new Permission(TestPermissionNode::Order, Action::Create);
        $deleteOrder = new Permission(TestPermissionNode::Order, Action::Delete);

        $set = PermissionSet::fromList([
            $readOrder,
            new Permission(TestPermissionNode::Order, Action::Read),
            $createOrder,
        ]);

        self::assertFalse($set->isEmpty());
        self::assertTrue($set->has($readOrder));
        self::assertTrue($set->has(new Permission(TestPermissionNode::Order, Action::Read)));
        self::assertTrue($set->has($createOrder));
        self::assertFalse($set->has($deleteOrder));
        self::assertCount(2, $set->all());
    }

    public function testSecurityScopesStoresAndRetrievesDistinctScopesByClass(): void
    {
        $empty = SecurityScopes::empty();
        self::assertTrue($empty->isEmpty());
        self::assertSame([], $empty->all());
        self::assertFalse($empty->has(TenantSecurityScope::class));
        self::assertNull($empty->get(TenantSecurityScope::class));

        $tenantScope = new TenantSecurityScope('acme');
        $regionScope = new RegionSecurityScope('eu-west');

        $scopes = SecurityScopes::fromList([$tenantScope, $regionScope]);

        self::assertFalse($scopes->isEmpty());
        self::assertTrue($scopes->has(TenantSecurityScope::class));
        self::assertTrue($scopes->has(RegionSecurityScope::class));
        self::assertSame($tenantScope, $scopes->get(TenantSecurityScope::class));
        self::assertSame($regionScope, $scopes->get(RegionSecurityScope::class));
        self::assertSame('eu-west', $scopes->get(RegionSecurityScope::class)->region);
        self::assertSame([$tenantScope, $regionScope], $scopes->all());
    }

    public function testSecurityScopesRejectsDuplicateScopeClass(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Duplicate security scope of type "%s".', TenantSecurityScope::class));

        new SecurityScopes(
            new TenantSecurityScope('acme'),
            new TenantSecurityScope('globex'),
        );
    }

    public function testAuthenticatedSubjectCarriesDefaultsAndConfiguredPermissionsAndScopes(): void
    {
        $defaultSubject = new AuthenticatedSubject('admin@example.com');
        self::assertSame('admin@example.com', $defaultSubject->identifier);
        self::assertTrue($defaultSubject->permissions->isEmpty());
        self::assertTrue($defaultSubject->scopes->isEmpty());

        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $tenantScope = new TenantSecurityScope('acme');
        $subject = new AuthenticatedSubject(
            identifier: 'tenant@acme.test',
            permissions: new PermissionSet($permission),
            scopes: new SecurityScopes($tenantScope),
        );

        self::assertSame('tenant@acme.test', $subject->identifier);
        self::assertTrue($subject->permissions->has($permission));
        self::assertSame($tenantScope, $subject->scopes->get(TenantSecurityScope::class));
    }

    public function testAuthenticatedSubjectRejectsBlankIdentifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Authenticated subject identifier cannot be empty.');

        new AuthenticatedSubject('   ');
    }

    public function testDecisionFactoriesAndBlankReasonRejection(): void
    {
        $granted = Decision::grant(DecisionAxis::Rbac, 'rbac.permission_granted', ['permission' => 'order:read']);
        self::assertTrue($granted->granted);
        self::assertSame(DecisionAxis::Rbac, $granted->axis);
        self::assertSame('rbac.permission_granted', $granted->reason);
        self::assertSame(['permission' => 'order:read'], $granted->context);

        $denied = Decision::deny(DecisionAxis::Scope, 'scope.mismatch', ['tenant' => 'acme']);
        self::assertFalse($denied->granted);
        self::assertSame(DecisionAxis::Scope, $denied->axis);
        self::assertSame('scope.mismatch', $denied->reason);
        self::assertSame(['tenant' => 'acme'], $denied->context);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Decision reason cannot be empty.');

        Decision::deny(DecisionAxis::Engine, '   ');
    }

    public function testAccessDeniedExceptionCarriesDecision(): void
    {
        $decision = Decision::deny(DecisionAxis::Scope, 'scope.tenant_mismatch');
        $exception = AccessDeniedException::fromDecision($decision);

        self::assertSame($decision, $exception->decision);
        self::assertSame('Access denied (scope: scope.tenant_mismatch).', $exception->getMessage());
    }

    public function testRbacPermissionStrategyEvaluatesPermissionPresence(): void
    {
        $strategy = new RbacPermissionStrategy();
        $readOrder = new Permission(TestPermissionNode::Order, Action::Read);
        $deleteOrder = new Permission(TestPermissionNode::Order, Action::Delete);
        $resource = new TestResourceContext();

        self::assertTrue($strategy->supports(null));
        self::assertTrue($strategy->supports($resource));

        $subject = new AuthenticatedSubject(
            identifier: 'user@acme.test',
            permissions: new PermissionSet($readOrder),
        );

        $granted = $strategy->evaluate($subject, $readOrder, null);
        self::assertTrue($granted->granted);
        self::assertSame(DecisionAxis::Rbac, $granted->axis);
        self::assertSame('rbac.permission_granted', $granted->reason);
        self::assertSame(['permission' => 'order:read'], $granted->context);

        $denied = $strategy->evaluate($subject, $deleteOrder, $resource);
        self::assertFalse($denied->granted);
        self::assertSame(DecisionAxis::Rbac, $denied->axis);
        self::assertSame('rbac.permission_missing', $denied->reason);
        self::assertSame(['permission' => 'order:delete'], $denied->context);
    }
}
