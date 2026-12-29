<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Domain\Security;

use App\Interview\Domain\Security\CollaboratorInterviewPermissionStrategy;
use App\Interview\Domain\Security\CollaboratorInterviewResourceContext;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\ResourceContextInterface;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\TestCase;

final class CollaboratorInterviewPermissionStrategyTest extends TestCase
{
    public function testSupportsOnlyCollaboratorInterviewResourceContext(): void
    {
        $strategy = new CollaboratorInterviewPermissionStrategy();
        $foreign = new class implements ResourceContextInterface {};

        self::assertFalse($strategy->supports(null));
        self::assertFalse($strategy->supports($foreign));
        self::assertTrue($strategy->supports(new CollaboratorInterviewResourceContext(InterviewId::generate())));
    }

    public function testCompleteAuthorizationMatrix(): void
    {
        $strategy = new CollaboratorInterviewPermissionStrategy();
        $interviewId = InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5a01');
        $otherInterviewId = InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5a02');
        $permission = new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Read);
        $resource = new CollaboratorInterviewResourceContext($interviewId);

        // 1. COLLABORATOR with matching CollaboratorAccessScope -> grant
        $validCollaborator = new AuthenticatedSubject(
            identifier: 'collaborator:01944c9b-2d4f-7b2a-9e21-8f2a1d3c5a10',
            permissions: new PermissionSet($permission),
            scopes: new SecurityScopes(
                ActorRoleScope::fromRole(ActorRole::COLLABORATOR),
                new CollaboratorAccessScope('01944c9b-2d4f-7b2a-9e21-8f2a1d3c5a10', $interviewId->toString(), '01944c9b-2d4f-7b2a-9e21-8f2a1d3c5a20'),
            ),
        );
        $granted = $strategy->evaluate($validCollaborator, $permission, $resource);
        self::assertTrue($granted->granted);
        self::assertSame(DecisionAxis::Scope, $granted->axis);
        self::assertSame('scope.collaborator_interview_granted', $granted->reason);

        // 2. COLLABORATOR with different interviewId -> deny
        $otherResourceDecision = $strategy->evaluate($validCollaborator, $permission, new CollaboratorInterviewResourceContext($otherInterviewId));
        self::assertFalse($otherResourceDecision->granted);
        self::assertSame('scope.collaborator_interview_mismatch', $otherResourceDecision->reason);

        // 3. COLLABORATOR without CollaboratorAccessScope -> deny
        $collabWithoutScope = new AuthenticatedSubject(
            identifier: 'collab@example.com',
            scopes: new SecurityScopes(ActorRoleScope::fromRole(ActorRole::COLLABORATOR)),
        );
        $missingAccessScope = $strategy->evaluate($collabWithoutScope, $permission, $resource);
        self::assertFalse($missingAccessScope->granted);
        self::assertSame('scope.collaborator_access_missing', $missingAccessScope->reason);

        // 4. LEAD -> deny (even if carrying CollaboratorAccessScope)
        $lead = new AuthenticatedSubject(
            identifier: 'lead@example.com',
            scopes: new SecurityScopes(
                ActorRoleScope::fromRole(ActorRole::LEAD),
                new CollaboratorAccessScope('c1', $interviewId->toString(), 's1'),
            ),
        );
        $leadDecision = $strategy->evaluate($lead, $permission, $resource);
        self::assertFalse($leadDecision->granted);
        self::assertSame('scope.actor_role_not_collaborator', $leadDecision->reason);

        // 5. CTO -> deny
        $cto = new AuthenticatedSubject(
            identifier: 'cto@example.com',
            scopes: new SecurityScopes(ActorRoleScope::fromRole(ActorRole::CTO)),
        );
        $ctoDecision = $strategy->evaluate($cto, $permission, $resource);
        self::assertFalse($ctoDecision->granted);
        self::assertSame('scope.actor_role_not_collaborator', $ctoDecision->reason);

        // 6. Missing ActorRoleScope -> deny
        $noRole = new AuthenticatedSubject(identifier: 'anon@example.com');
        $noRoleDecision = $strategy->evaluate($noRole, $permission, $resource);
        self::assertFalse($noRoleDecision->granted);
        self::assertSame('scope.actor_role_missing', $noRoleDecision->reason);

        // 7. Unsupported resource (null and foreign) -> deny
        $nullResourceDecision = $strategy->evaluate($validCollaborator, $permission, null);
        self::assertFalse($nullResourceDecision->granted);
        self::assertSame('scope.unsupported_resource', $nullResourceDecision->reason);

        $foreignResourceDecision = $strategy->evaluate($validCollaborator, $permission, new class implements ResourceContextInterface {});
        self::assertFalse($foreignResourceDecision->granted);
        self::assertSame('scope.unsupported_resource', $foreignResourceDecision->reason);

        // 8. DecisionMaker integration: grants on matching resource, abstains fail-closed on foreign resource
        $decisionMaker = new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            $strategy,
        ]);
        self::assertTrue($decisionMaker->decideOn($validCollaborator, $permission, $resource)->granted);
        self::assertFalse($decisionMaker->decideOn($validCollaborator, $permission, new class implements ResourceContextInterface {})->granted);
    }
}
