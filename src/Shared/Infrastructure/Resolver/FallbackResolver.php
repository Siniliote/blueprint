<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;

final readonly class FallbackResolver
{
    public function __construct(
        private ProblemTypeCatalog $catalog,
    ) {
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        $type = ProblemType::Generic;

        return new ProblemDetails(
            type: $this->catalog->typeUri($type),
            title: $type->title(),
            status: $type->status(),
            code: $type->code(),
            detail: null,
            instance: $instance,
        );
    }
}
