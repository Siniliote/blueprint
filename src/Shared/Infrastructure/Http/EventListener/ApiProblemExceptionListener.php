<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\EventListener;

use App\Shared\Infrastructure\Http\ApiProblem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class ApiProblemExceptionListener
{
    public function __construct(
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }

        $throwable = $event->getThrowable();
        [$status, $headers] = $this->resolveStatusAndHeaders($throwable);

        $title = Response::$statusTexts[$status] ?? 'Error';
        $detail = ($status < Response::HTTP_INTERNAL_SERVER_ERROR || $this->debug)
            ? $throwable->getMessage()
            : 'An unexpected error occurred.';

        $problem = (new ApiProblem(
            title: $title,
            status: $status,
            detail: $detail,
            instance: $request->getPathInfo(),
        ));

        $validationException = $this->extractValidationException($throwable);

        if (null !== $validationException) {
            $problem
                ->setTitle('Validation Failed')
                ->setDetail('One or more fields failed validation.');

            $violations = [];
            foreach ($validationException->getViolations() as $violation) {
                $violations[] = [
                    'propertyPath' => $violation->getPropertyPath(),
                    'message' => (string) $violation->getMessage(),
                    'code' => $violation->getCode(),
                ];
            }

            $problem['violations'] = $violations;
        }

        $headers['Content-Type'] = ApiProblem::CONTENT_TYPE_JSON;

        $event->setResponse(new JsonResponse($problem->toArray(), $status, $headers));
    }

    /**
     * @return array{int, array<string, string>}
     */
    private function resolveStatusAndHeaders(\Throwable $throwable): array
    {
        if ($throwable instanceof HttpExceptionInterface) {
            /** @var array<string, string> $headers */
            $headers = $throwable->getHeaders();

            return [$throwable->getStatusCode(), $headers];
        }

        $reflection = new \ReflectionClass($throwable);
        $attributes = $reflection->getAttributes(WithHttpStatus::class);

        if ([] !== $attributes) {
            /** @var WithHttpStatus $attribute */
            $attribute = $attributes[0]->newInstance();

            return [$attribute->statusCode, $attribute->headers];
        }

        return [Response::HTTP_INTERNAL_SERVER_ERROR, []];
    }

    private function extractValidationException(\Throwable $throwable): ?ValidationFailedException
    {
        if ($throwable instanceof ValidationFailedException) {
            return $throwable;
        }

        $previous = $throwable->getPrevious();

        if ($previous instanceof ValidationFailedException) {
            return $previous;
        }

        return null;
    }
}
