<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Resolver\ChainProblemResolver;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
final readonly class ProblemInstanceListener
{
    public const string PROBLEM_ATTRIBUTE = '_problem_details';

    public function __construct(
        private ProblemInstanceIdGenerator $instanceIdGenerator,
        private ChainProblemResolver $problemResolver,
        private ProblemDetailsNormalizer $normalizer,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }

        $throwable = $event->getThrowable();
        $instance = $this->instanceIdGenerator->generate();
        $problem = $this->problemResolver->resolve($throwable, $instance);

        $request->attributes->set(self::PROBLEM_ATTRIBUTE, $problem);

        $headers = [];
        if ($throwable instanceof HttpExceptionInterface) {
            /** @var array<string, string> $headers */
            $headers = $throwable->getHeaders();
        }
        $headers['Content-Type'] = ProblemDetails::CONTENT_TYPE;

        $event->setResponse(new JsonResponse(
            data: $this->normalizer->normalize($problem),
            status: $problem->status,
            headers: $headers,
        ));
    }
}
