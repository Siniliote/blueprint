<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\Security;

use App\Interview\Domain\Security\InterviewLeadPermissionStrategy;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewPermissionNodeProvider;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\ResourceContextInterface;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InterviewLeadPermissionStrategyTest extends TestCase
{
    public function testPermissionNodesAndProviderExposeAllInterviewNodes(): void
    {
        $provider = new InterviewPermissionNodeProvider();

        self::assertSame('collaborator', InterviewPermissionNode::Collaborator->value());
        self::assertSame('interview', InterviewPermissionNode::Interview->value());
        self::assertSame('interview_access', InterviewPermissionNode::InterviewAccess->value());
        self::assertSame('collaborator_interview', InterviewPermissionNode::CollaboratorInterview->value());
        self::assertSame(
            [
                InterviewPermissionNode::Collaborator,
                InterviewPermissionNode::Interview,
                InterviewPermissionNode::InterviewAccess,
                InterviewPermissionNode::CollaboratorInterview,
            ],
            $provider->provide(),
        );
    }

    public function testSupportsOnlyInterviewResourceContext(): void
    {
        $strategy = new InterviewLeadPermissionStrategy();
        $foreignResource = new class implements ResourceContextInterface {};

        self::assertFalse($strategy->supports(null));
        self::assertFalse($strategy->supports($foreignResource));
        self::assertTrue($strategy->supports(new InterviewResourceContext()));
    }

    public function testEvaluateDeniesUnsupportedResource(): void
    {
        $strategy = new InterviewLeadPermissionStrategy();
        $foreignResource = new class implements ResourceContextInterface {};
        $permission = new Permission(InterviewPermissionNode::Interview, Action::Read);
        $leadSubject = new AuthenticatedSubject(
            identifier: 'lead@example.com',
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );

        $nullDecision = $strategy->evaluate($leadSubject, $permission, null);
        self::assertFalse($nullDecision->granted);
        self::assertSame(DecisionAxis::Scope, $nullDecision->axis);
        self::assertSame('scope.unsupported_resource', $nullDecision->reason);

        $foreignDecision = $strategy->evaluate($leadSubject, $permission, $foreignResource);
        self::assertFalse($foreignDecision->granted);
        self::assertSame(DecisionAxis::Scope, $foreignDecision->axis);
        self::assertSame('scope.unsupported_resource', $foreignDecision->reason);
    }

    public function testEvaluateDeniesWhenActorRoleScopeIsMissingFailClosed(): void
    {
        $strategy = new InterviewLeadPermissionStrategy();
        $permission = new Permission(InterviewPermissionNode::Collaborator, Action::Create);

        $decision = $strategy->evaluate(
            new AuthenticatedSubject('someone@example.com'),
            $permission,
            new InterviewResourceContext(),
        );

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Scope, $decision->axis);
        self::assertSame('scope.actor_role_missing', $decision->reason);
        self::assertSame(['permission' => 'collaborator:create'], $decision->context);
    }

    #[DataProvider('provideActorRoleEvaluationCases')]
    public function testEvaluateAuthorizesOnlyLeadRole(
        ActorRole $role,
        bool $expectedGranted,
        string $expectedReason,
    ): void {
        $strategy = new InterviewLeadPermissionStrategy();
        $permission = new Permission(InterviewPermissionNode::Interview, Action::Read);
        $subject = new AuthenticatedSubject(
            identifier: 'actor@example.com',
            scopes: new SecurityScopes(new ActorRoleScope($role)),
        );

        $decision = $strategy->evaluate($subject, $permission, new InterviewResourceContext());

        self::assertSame($expectedGranted, $decision->granted);
        self::assertSame(DecisionAxis::Scope, $decision->axis);
        self::assertSame($expectedReason, $decision->reason);
        self::assertSame(
            [
                'permission' => 'interview:read',
                'role' => $role->value,
            ],
            $decision->context,
        );
    }

    /**
     * @return iterable<string, array{ActorRole, bool, string}>
     */
    public static function provideActorRoleEvaluationCases(): iterable
    {
        yield 'LEAD is granted' => [ActorRole::LEAD, true, 'scope.actor_role_lead_granted'];
        yield 'COLLABORATOR is denied' => [ActorRole::COLLABORATOR, false, 'scope.actor_role_not_lead'];
        yield 'CTO is denied' => [ActorRole::CTO, false, 'scope.actor_role_not_lead'];
    }

    public function testAbstainsOnForeignResourceInPermissionDecisionMaker(): void
    {
        $permission = new Permission(InterviewPermissionNode::Interview, Action::Read);
        $decisionMaker = new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new InterviewLeadPermissionStrategy(),
        ]);

        $leadSubject = new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet($permission),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );

        $interviewDecision = $decisionMaker->decideOn($leadSubject, $permission, new InterviewResourceContext());
        self::assertTrue($interviewDecision->granted);

        $foreignResource = new class implements ResourceContextInterface {};
        $foreignDecision = $decisionMaker->decideOn($leadSubject, $permission, $foreignResource);
        self::assertFalse($foreignDecision->granted);
        self::assertSame(DecisionAxis::Engine, $foreignDecision->axis);
        self::assertSame('engine.no_scope_strategy', $foreignDecision->reason);
    }
}
