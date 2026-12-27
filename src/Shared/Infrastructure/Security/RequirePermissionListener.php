<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\AuthenticatedUserInterface;
use App\Shared\Domain\Security\Exception\AccessDeniedException as DomainAccessDeniedException;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\UserInterface\Security\Attribute\RequirePermission;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException as SymfonyAccessDeniedException;

#[AsEventListener(event: KernelEvents::CONTROLLER)]
final readonly class RequirePermissionListener
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private PermissionDecisionMaker $decisionMaker,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        /** @var list<RequirePermission> $attributes */
        $attributes = $event->getAttributes(RequirePermission::class);
        if ([] === $attributes) {
            return;
        }

        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof AuthenticatedUserInterface) {
            throw new SymfonyAccessDeniedException('Authentication required.');
        }

        $subject = $user->toAuthenticatedSubject();

        foreach ($attributes as $attribute) {
            $permission = $attribute->toPermission();
            $decision = $this->decisionMaker->decide($subject, $permission);
            if (!$decision->granted) {
                $this->logger?->info('Declarative permission check denied.', [
                    'subject' => $subject->identifier,
                    'permission' => $permission->key(),
                    'axis' => $decision->axis->value,
                    'reason' => $decision->reason,
                    'context' => $decision->context,
                ]);

                throw DomainAccessDeniedException::fromDecision($decision);
            }
        }
    }
}
