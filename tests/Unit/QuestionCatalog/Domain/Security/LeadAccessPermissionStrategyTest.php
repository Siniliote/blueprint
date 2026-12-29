<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Domain\Security;

use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\Security\LeadAccessPermissionStrategy;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNode;
use App\QuestionCatalog\Domain\Security\QuestionCatalogPermissionNodeProvider;
use App\QuestionCatalog\Domain\Security\QuestionCatalogResourceContext;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\Shared\Domain\Security\Action;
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

final class LeadAccessPermissionStrategyTest extends TestCase
{
    public function testPermissionNodesAndProviderExposeAllQuestionCatalogNodes(): void
    {
        $provider = new QuestionCatalogPermissionNodeProvider();

        self::assertSame('question_theme', QuestionCatalogPermissionNode::QuestionTheme->value());
        self::assertSame('question', QuestionCatalogPermissionNode::Question->value());
        self::assertSame('question_template', QuestionCatalogPermissionNode::QuestionTemplate->value());
        self::assertSame(
            [
                QuestionCatalogPermissionNode::QuestionTheme,
                QuestionCatalogPermissionNode::Question,
                QuestionCatalogPermissionNode::QuestionTemplate,
            ],
            $provider->provide(),
        );
    }

    public function testActorRoleScopeFromRoleAndFromString(): void
    {
        $lead = ActorRoleScope::fromRole(ActorRole::LEAD);
        $collaborator = ActorRoleScope::fromString('COLLABORATOR');
        $cto = ActorRoleScope::fromString('CTO');

        self::assertSame(ActorRole::LEAD, $lead->role());
        self::assertTrue($lead->isLead());

        self::assertSame(ActorRole::COLLABORATOR, $collaborator->role());
        self::assertFalse($collaborator->isLead());

        self::assertSame(ActorRole::CTO, $cto->role());
        self::assertFalse($cto->isLead());
    }

    #[DataProvider('provideInvalidActorRoles')]
    public function testActorRoleScopeFromStringRejectsInvalidValuesFailClosed(string $invalidRole): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Invalid actor role "%s".', $invalidRole));

        ActorRoleScope::fromString($invalidRole);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidActorRoles(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'padded LEAD' => [' LEAD '];
        yield 'lowercase lead' => ['lead'];
        yield 'unknown role' => ['ADMIN'];
    }

    public function testSupportsOnlyQuestionCatalogResourceContext(): void
    {
        $strategy = new LeadAccessPermissionStrategy();
        $foreignResource = new class implements ResourceContextInterface {};

        self::assertFalse($strategy->supports(null));
        self::assertFalse($strategy->supports($foreignResource));
        self::assertTrue($strategy->supports(new QuestionCatalogResourceContext()));
    }

    public function testEvaluateDeniesUnsupportedResource(): void
    {
        $strategy = new LeadAccessPermissionStrategy();
        $foreignResource = new class implements ResourceContextInterface {};
        $permission = new Permission(QuestionCatalogPermissionNode::Question, Action::Read);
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
        $strategy = new LeadAccessPermissionStrategy();
        $permission = new Permission(QuestionCatalogPermissionNode::QuestionTheme, Action::Create);

        $decision = $strategy->evaluate(
            new AuthenticatedSubject('someone@example.com'),
            $permission,
            new QuestionCatalogResourceContext(),
        );

        self::assertFalse($decision->granted);
        self::assertSame(DecisionAxis::Scope, $decision->axis);
        self::assertSame('scope.actor_role_missing', $decision->reason);
        self::assertSame(['permission' => 'question_theme:create'], $decision->context);
    }

    #[DataProvider('provideActorRoleEvaluationCases')]
    public function testEvaluateAuthorizesOnlyLeadRole(
        ActorRole $role,
        bool $expectedGranted,
        string $expectedReason,
    ): void {
        $strategy = new LeadAccessPermissionStrategy();
        $permission = new Permission(QuestionCatalogPermissionNode::QuestionTemplate, Action::Read);
        $subject = new AuthenticatedSubject(
            identifier: 'actor@example.com',
            scopes: new SecurityScopes(new ActorRoleScope($role)),
        );

        $decision = $strategy->evaluate($subject, $permission, new QuestionCatalogResourceContext());

        self::assertSame($expectedGranted, $decision->granted);
        self::assertSame(DecisionAxis::Scope, $decision->axis);
        self::assertSame($expectedReason, $decision->reason);
        self::assertSame(
            [
                'permission' => 'question_template:read',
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
        $permission = new Permission(QuestionCatalogPermissionNode::Question, Action::Read);
        $decisionMaker = new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new LeadAccessPermissionStrategy(),
        ]);

        $leadSubject = new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet($permission),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );

        // On QuestionCatalogResourceContext -> granted
        $catalogDecision = $decisionMaker->decideOn($leadSubject, $permission, new QuestionCatalogResourceContext());
        self::assertTrue($catalogDecision->granted);

        // On unrelated resource -> strategy abstains, engine fails closed with engine.no_scope_strategy
        $foreignResource = new class implements ResourceContextInterface {};
        $foreignDecision = $decisionMaker->decideOn($leadSubject, $permission, $foreignResource);
        self::assertFalse($foreignDecision->granted);
        self::assertSame(DecisionAxis::Engine, $foreignDecision->axis);
        self::assertSame('engine.no_scope_strategy', $foreignDecision->reason);
    }
}
