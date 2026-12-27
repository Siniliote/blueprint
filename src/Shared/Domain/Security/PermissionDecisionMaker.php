<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

/**
 * Fail-closed, deny-overrides authorization decision engine.
 */
final readonly class PermissionDecisionMaker
{
    /** @var list<PermissionStrategyInterface> */
    private array $strategies;

    /**
     * @param iterable<PermissionStrategyInterface> $strategies
     */
    public function __construct(iterable $strategies = [])
    {
        $collected = [];
        foreach ($strategies as $strategy) {
            $collected[] = $strategy;
        }

        $this->strategies = $collected;
    }

    /**
     * Evaluates permission without a resource context (RBAC axis only).
     */
    public function decide(AuthenticatedSubject $subject, Permission $permission): Decision
    {
        $evaluated = 0;

        foreach ($this->strategies as $strategy) {
            if (!$strategy->supports(null)) {
                continue;
            }

            ++$evaluated;
            $decision = $strategy->evaluate($subject, $permission, null);
            if (!$decision->granted) {
                return $decision;
            }
        }

        if (0 === $evaluated) {
            return Decision::deny(
                axis: DecisionAxis::Engine,
                reason: 'engine.no_applicable_strategy',
                context: ['permission' => $permission->key()],
            );
        }

        return Decision::grant(
            axis: DecisionAxis::Engine,
            reason: 'engine.granted',
            context: ['permission' => $permission->key()],
        );
    }

    /**
     * Evaluates permission against a concrete resource context (RBAC + Scope axes).
     * Requires at least one scope strategy to evaluate and grant access.
     */
    public function decideOn(
        AuthenticatedSubject $subject,
        Permission $permission,
        ResourceContextInterface $resource,
    ): Decision {
        $evaluated = 0;
        $scopeEvaluated = 0;

        foreach ($this->strategies as $strategy) {
            if (!$strategy->supports($resource)) {
                continue;
            }

            ++$evaluated;
            $decision = $strategy->evaluate($subject, $permission, $resource);
            if (!$decision->granted) {
                return $decision;
            }

            if (DecisionAxis::Scope === $decision->axis) {
                ++$scopeEvaluated;
            }
        }

        if (0 === $evaluated) {
            return Decision::deny(
                axis: DecisionAxis::Engine,
                reason: 'engine.no_applicable_strategy',
                context: [
                    'permission' => $permission->key(),
                    'resource' => $resource::class,
                ],
            );
        }

        if (0 === $scopeEvaluated) {
            return Decision::deny(
                axis: DecisionAxis::Engine,
                reason: 'engine.no_scope_strategy',
                context: [
                    'permission' => $permission->key(),
                    'resource' => $resource::class,
                ],
            );
        }

        return Decision::grant(
            axis: DecisionAxis::Engine,
            reason: 'engine.granted',
            context: [
                'permission' => $permission->key(),
                'resource' => $resource::class,
            ],
        );
    }
}
