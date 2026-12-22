<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Infrastructure\Validation\ViolationsToErrorsMapper;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[AsTaggedItem(priority: 100)]
final readonly class ValidationFailedResolver implements ProblemResolverInterface
{
    public function __construct(
        private ProblemTypeCatalog $catalog,
        private ViolationsToErrorsMapper $violationsMapper,
    ) {
    }

    public function supports(\Throwable $throwable): bool
    {
        return null !== $this->extractValidationException($throwable);
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        $validationException = $this->extractValidationException($throwable);
        \assert($validationException instanceof ValidationFailedException);

        $type = ProblemType::ValidationFailed;

        return new ProblemDetails(
            type: $this->catalog->typeUri($type),
            title: $type->title(),
            status: $type->status(),
            code: $type->code(),
            detail: 'One or more fields failed validation.',
            instance: $instance,
            errors: $this->violationsMapper->map($validationException->getViolations()),
        );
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
