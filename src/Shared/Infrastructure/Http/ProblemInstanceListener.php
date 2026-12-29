<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Resolver\ChainProblemResolver;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::EXCEPTION, priority: -1)]
final readonly class ProblemInstanceListener
{
    public const string PROBLEM_ATTRIBUTE = '_problem_details';

    public function __construct(
        private ProblemInstanceIdGenerator $instanceIdGenerator,
        private ChainProblemResolver $problemResolver,
        private ProblemDetailsNormalizer $normalizer,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        if ('/api' !== $path && !str_starts_with($path, '/api/')) {
            return;
        }

        $throwable = $event->getThrowable();
        $instance = $this->instanceIdGenerator->generate();
        $problem = $this->problemResolver->resolve($throwable, $instance);

        $request->attributes->set(self::PROBLEM_ATTRIBUTE, $problem);
        $this->logProblem($problem, $throwable);

        $headers = [];
        if ($throwable instanceof HttpExceptionInterface) {
            /** @var array<string, string> $headers */
            $headers = $throwable->getHeaders();
        }
        $headers = [...$headers, ...$this->problemResolver->resolveHeaders($throwable)];
        $headers['Content-Type'] = ProblemDetails::CONTENT_TYPE;

        $event->setResponse(new JsonResponse(
            data: $this->normalizer->normalize($problem),
            status: $problem->status,
            headers: $headers,
        ));
    }

    private function logProblem(ProblemDetails $problem, \Throwable $throwable): void
    {
        if (null === $this->logger) {
            return;
        }

        $context = [
            'problem.instance' => $problem->instance,
            'problem.type' => $problem->type,
            'problem.code' => $problem->code,
            'problem.status' => $problem->status,
            'exception' => $throwable,
        ];

        if ($problem->status >= 500) {
            $this->logger->error(
                sprintf('Unhandled API exception [%s]: %s', $problem->instance ?? 'n/a', $throwable->getMessage()),
                $context,
            );

            return;
        }

        $this->logger->info(
            sprintf('API problem [%s] (%s): %s', $problem->instance ?? 'n/a', $problem->code, $throwable->getMessage()),
            $context,
        );
    }
}
