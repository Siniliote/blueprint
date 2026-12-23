<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Resolver;

use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemTypeCatalog;
use App\User\Domain\Exception\InvalidEmailException;
use App\User\Domain\Exception\InvalidUserIdException;
use App\User\Domain\Exception\UserEmailAlreadyExistsException;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Infrastructure\Problem\UserProblemType;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 85)]
final readonly class UserDomainExceptionResolver implements ProblemResolverInterface
{
    /** @var array<class-string<\Throwable>, UserProblemType> */
    private const array EXCEPTION_MAP = [
        InvalidUserIdException::class => UserProblemType::InvalidUserId,
        InvalidEmailException::class => UserProblemType::InvalidEmail,
        UserNotFoundException::class => UserProblemType::UserNotFound,
        UserEmailAlreadyExistsException::class => UserProblemType::UserEmailAlreadyExists,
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
