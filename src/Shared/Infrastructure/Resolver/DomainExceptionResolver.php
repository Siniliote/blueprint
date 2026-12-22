<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use App\User\Domain\Exception\InvalidEmailException;
use App\User\Domain\Exception\InvalidUserIdException;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Exception\UserNotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 80)]
final readonly class DomainExceptionResolver implements ProblemResolverInterface
{
    /** @var array<class-string<\Throwable>, ProblemType> */
    private const array EXCEPTION_MAP = [
        InvalidUserIdException::class => ProblemType::InvalidUserId,
        InvalidEmailException::class => ProblemType::InvalidEmail,
        UserNotFoundException::class => ProblemType::UserNotFound,
        UserEmailAlreadyExistsException::class => ProblemType::UserEmailAlreadyExists,
    ];

    public function __construct(
        private ProblemTypeCatalog $catalog,
    ) {
    }

    public function supports(\Throwable $throwable): bool
    {
        return isset(self::EXCEPTION_MAP[$throwable::class]);
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        $type = self::EXCEPTION_MAP[$throwable::class];

        return new ProblemDetails(
            type: $this->catalog->typeUri($type),
            title: $type->title(),
            status: $type->status(),
            code: $type->code(),
            detail: $throwable->getMessage(),
            instance: $instance,
        );
    }
}
