<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Problem\ProblemDetails;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE)]
final readonly class ProblemContentTypeListener
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if (!$event->getRequest()->attributes->has(ProblemInstanceListener::PROBLEM_ATTRIBUTE)) {
            return;
        }

        $event->getResponse()->headers->set('Content-Type', ProblemDetails::CONTENT_TYPE);
    }
}
