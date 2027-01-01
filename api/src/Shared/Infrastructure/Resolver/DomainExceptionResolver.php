<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Domain\Exception\ValidationException;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Infrastructure\Validation\PropertyPathToJsonPointer;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use App\Shared\Problem\ValidationError;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 80)]
final readonly class DomainExceptionResolver implements ProblemResolverInterface
{
    public function __construct(
        private ProblemTypeCatalog $catalog,
        private PropertyPathToJsonPointer $pointerConverter,
    ) {
    }

    public function supports(\Throwable $throwable): bool
    {
        return $throwable instanceof ValidationException
            || $throwable instanceof AccessDeniedException;
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        if ($throwable instanceof AccessDeniedException) {
            $type = ProblemType::Forbidden;

            return new ProblemDetails(
                type: $this->catalog->typeUri($type),
                title: $type->title(),
                status: $type->status(),
                code: $type->code(),
                detail: null,
                instance: $instance,
            );
        }

        \assert($throwable instanceof ValidationException);

        $type = ProblemType::ValidationFailed;
        $errors = [];

        foreach ($throwable->errors() as $field => $message) {
            $errors[] = new ValidationError(
                pointer: $this->pointerConverter->convert($field),
                detail: $message,
            );
        }

        return new ProblemDetails(
            type: $this->catalog->typeUri($type),
            title: $type->title(),
            status: $type->status(),
            code: $type->code(),
            detail: $throwable->getMessage(),
            instance: $instance,
            errors: $errors,
        );
    }
}
