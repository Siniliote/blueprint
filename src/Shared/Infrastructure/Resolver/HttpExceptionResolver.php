<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

#[AsTaggedItem(priority: 40)]
final readonly class HttpExceptionResolver implements ProblemResolverInterface
{
    public function __construct(
        private ProblemTypeCatalog $catalog,
    ) {
    }

    public function supports(\Throwable $throwable): bool
    {
        return $throwable instanceof HttpExceptionInterface;
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        \assert($throwable instanceof HttpExceptionInterface);

        $status = $throwable->getStatusCode();

        if ($status >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            $generic = ProblemType::Generic;

            return new ProblemDetails(
                type: $this->catalog->typeUri($generic),
                title: $generic->title(),
                status: $generic->status(),
                code: $generic->code(),
                detail: null,
                instance: $instance,
            );
        }

        $type = ProblemType::tryFromHttpStatus($status);

        if (null !== $type) {
            return new ProblemDetails(
                type: $this->catalog->typeUri($type),
                title: $type->title(),
                status: $status,
                code: $type->code(),
                detail: null,
                instance: $instance,
            );
        }

        return new ProblemDetails(
            type: ProblemTypeCatalog::ABOUT_BLANK,
            title: Response::$statusTexts[$status] ?? 'Client Error',
            status: $status,
            code: 'client_error',
            detail: null,
            instance: $instance,
        );
    }
}
