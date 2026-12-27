<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 60)]
final readonly class UniqueConstraintViolationResolver implements ProblemResolverInterface
{
    public function __construct(
        private ProblemTypeCatalog $catalog,
    ) {
    }

    public function supports(\Throwable $throwable): bool
    {
        return $throwable instanceof UniqueConstraintViolationException;
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        $type = ProblemType::Conflict;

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
