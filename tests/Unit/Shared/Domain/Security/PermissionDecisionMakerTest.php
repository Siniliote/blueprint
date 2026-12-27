<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\PermissionStrategyInterface;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\ResourceContextInterface;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestResourceContext;
use PHPUnit\Framework\TestCase;

final class PermissionDecisionMakerTest extends TestCase
{
    public function testDecideDeniesWhenNoStrategyIsRegistered(): void
    {
        $maker = new PermissionDecisionMaker([]);
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));

        $decision = $maker->decide($subject, $permission);

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Engine, $decision->axis);
        self::assertSame('engine.no_applicable_strategy', $decision->reason);
        self::assertSame(['permission' => 'order:read'], $decision->context);
    }

    public function testDecideDeniesWhenAllStrategiesAbstain(): void
    {
        $maker = new PermissionDecisionMaker([
            $this->createAbstainingStrategy(),
            $this->createAbstainingStrategy(),
        ]);
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));

        $decision = $maker->decide($subject, $permission);

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Engine, $decision->axis);
        self::assertSame('engine.no_applicable_strategy', $decision->reason);
    }

    public function testDecideShortCircuitsImmediatelyOnDenyOverride(): void
    {
        $calledAfterDeny = false;
        $denyDecision = Decision::deny(DecisionAxis::Rbac, 'rbac.explicit_deny', ['code' => 'blocked']);

        $maker = new PermissionDecisionMaker([
            $this->createStrategy(
                supports: static fn (?ResourceContextInterface $resource): bool => true,
                evaluate: static fn (): Decision => $denyDecision,
            ),
            $this->createStrategy(
                supports: static fn (?ResourceContextInterface $resource): bool => true,
                evaluate: static function () use (&$calledAfterDeny): Decision {
                    $calledAfterDeny = true;

                    return Decision::grant(DecisionAxis::Rbac, 'rbac.should_not_run');
                },
            ),
        ]);

        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));

        $decision = $maker->decide($subject, $permission);

        self::assertSame($denyDecision, $decision);
        self::assertFalse($calledAfterDeny);
    }

    public function testDecideGrantsWhenAllApplicableStrategiesGrant(): void
    {
        $maker = new PermissionDecisionMaker([
            $this->createAbstainingStrategy(),
            new RbacPermissionStrategy(),
        ]);
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));

        $decision = $maker->decide($subject, $permission);

        self::assertTrue($decision->granted);
        self::assertSame(DecisionAxis::Engine, $decision->axis);
        self::assertSame('engine.granted', $decision->reason);
        self::assertSame(['permission' => 'order:read'], $decision->context);
    }

    public function testDecideOnDeniesWhenNoStrategyIsRegistered(): void
    {
        $maker = new PermissionDecisionMaker([]);
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        $decision = $maker->decideOn($subject, $permission, $resource);

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Engine, $decision->axis);
        self::assertSame('engine.no_applicable_strategy', $decision->reason);
        self::assertSame([
            'permission' => 'order:read',
            'resource' => TestResourceContext::class,
        ], $decision->context);
    }

    public function testDecideOnDeniesWhenAllStrategiesAbstain(): void
    {
        $maker = new PermissionDecisionMaker([
            $this->createAbstainingStrategy(),
        ]);
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        $decision = $maker->decideOn($subject, $permission, $resource);

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Engine, $decision->axis);
        self::assertSame('engine.no_applicable_strategy', $decision->reason);
    }

    public function testDecideOnDeniesWhenOnlyRbacGrantsWithoutApplicableScopeStrategy(): void
    {
        $maker = new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            $this->createAbstainingStrategy(),
        ]);
        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        $decision = $maker->decideOn($subject, $permission, $resource);

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Engine, $decision->axis);
        self::assertSame('engine.no_scope_strategy', $decision->reason);
        self::assertSame([
            'permission' => 'order:read',
            'resource' => TestResourceContext::class,
        ], $decision->context);
    }

    public function testDecideOnShortCircuitsWhenRbacDeniesBeforeScopeStrategy(): void
    {
        $scopeEvaluated = false;
        $maker = new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            $this->createStrategy(
                supports: static fn (?ResourceContextInterface $resource): bool => $resource instanceof TestResourceContext,
                evaluate: static function () use (&$scopeEvaluated): Decision {
                    $scopeEvaluated = true;

                    return Decision::grant(DecisionAxis::Scope, 'scope.granted');
                },
            ),
        ]);

        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', PermissionSet::empty());
        $resource = new TestResourceContext();

        $decision = $maker->decideOn($subject, $permission, $resource);

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Rbac, $decision->axis);
        self::assertSame('rbac.permission_missing', $decision->reason);
        self::assertFalse($scopeEvaluated);
    }

    public function testDecideOnDeniesWhenRbacGrantsButScopeStrategyDenies(): void
    {
        $subsequentEvaluated = false;
        $scopeDeny = Decision::deny(DecisionAxis::Scope, 'scope.tenant_mismatch', ['tenant' => 'acme']);

        $maker = new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            $this->createStrategy(
                supports: static fn (?ResourceContextInterface $resource): bool => $resource instanceof TestResourceContext,
                evaluate: static fn (): Decision => $scopeDeny,
            ),
            $this->createStrategy(
                supports: static fn (?ResourceContextInterface $resource): bool => $resource instanceof TestResourceContext,
                evaluate: static function () use (&$subsequentEvaluated): Decision {
                    $subsequentEvaluated = true;

                    return Decision::grant(DecisionAxis::Scope, 'scope.should_not_run');
                },
            ),
        ]);

        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        $decision = $maker->decideOn($subject, $permission, $resource);

        self::assertSame($scopeDeny, $decision);
        self::assertFalse($subsequentEvaluated);
    }

    public function testDecideOnGrantsWhenRbacAndScopeStrategyBothGrant(): void
    {
        $maker = new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            $this->createStrategy(
                supports: static fn (?ResourceContextInterface $resource): bool => $resource instanceof TestResourceContext,
                evaluate: static fn (): Decision => Decision::grant(DecisionAxis::Scope, 'scope.tenant_matched'),
            ),
        ]);

        $permission = new Permission(TestPermissionNode::Order, Action::Read);
        $subject = new AuthenticatedSubject('user@example.com', new PermissionSet($permission));
        $resource = new TestResourceContext();

        $decision = $maker->decideOn($subject, $permission, $resource);

        self::assertTrue($decision->granted);
        self::assertSame(DecisionAxis::Engine, $decision->axis);
        self::assertSame('engine.granted', $decision->reason);
        self::assertSame([
            'permission' => 'order:read',
            'resource' => TestResourceContext::class,
        ], $decision->context);
    }

    private function createAbstainingStrategy(): PermissionStrategyInterface
    {
        return $this->createStrategy(
            supports: static fn (?ResourceContextInterface $resource): bool => false,
            evaluate: static fn (): Decision => throw new \LogicException('Abstaining strategy must not be evaluated.'),
        );
    }

    /**
     * @param callable(?ResourceContextInterface): bool                                       $supports
     * @param callable(AuthenticatedSubject, Permission, ?ResourceContextInterface): Decision $evaluate
     */
    private function createStrategy(callable $supports, callable $evaluate): PermissionStrategyInterface
    {
        return new class($supports, $evaluate) implements PermissionStrategyInterface {
            /**
             * @param callable(?ResourceContextInterface): bool                                       $supports
             * @param callable(AuthenticatedSubject, Permission, ?ResourceContextInterface): Decision $evaluate
             */
            public function __construct(
                private readonly mixed $supports,
                private readonly mixed $evaluate,
            ) {
            }

            public function supports(?ResourceContextInterface $resource): bool
            {
                return ($this->supports)($resource);
            }

            public function evaluate(
                AuthenticatedSubject $subject,
                Permission $permission,
                ?ResourceContextInterface $resource,
            ): Decision {
                return ($this->evaluate)($subject, $permission, $resource);
            }
        };
    }
}
