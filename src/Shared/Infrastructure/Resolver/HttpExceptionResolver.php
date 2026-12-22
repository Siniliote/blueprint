<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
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
        $type = ProblemType::fromHttpStatus($status);

        // Technical errors never leak internal exception messages in detail
        return new ProblemDetails(
            type: $this->catalog->typeUri($type),
            title: $type->title(),
            status: $status >= 500 ? ProblemType::Generic->status() : $status,
            code: $type->code(),
            detail: null,
            instance: $instance,
        );
    }
}
