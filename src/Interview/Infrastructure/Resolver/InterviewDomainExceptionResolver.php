<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Resolver;

use App\Interview\Domain\Exception\CollaboratorNameAlreadyExistsException;
use App\Interview\Domain\Exception\CollaboratorNotFoundException;
use App\Interview\Domain\Exception\InterviewAccessAlreadyExistsException;
use App\Interview\Domain\Exception\InterviewAccessAuthenticationFailedException;
use App\Interview\Domain\Exception\InterviewAccessNotActiveException;
use App\Interview\Domain\Exception\InterviewAlreadyExistsForPeriodException;
use App\Interview\Domain\Exception\InterviewEntryNotFoundException;
use App\Interview\Domain\Exception\InterviewNotEditableException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Exception\InvalidAccessExpirationException;
use App\Interview\Domain\Exception\InvalidAccessPasswordException;
use App\Interview\Domain\Exception\InvalidCollaboratorIdException;
use App\Interview\Domain\Exception\InvalidCollaboratorNameException;
use App\Interview\Domain\Exception\InvalidCollaboratorProfileException;
use App\Interview\Domain\Exception\InvalidInterviewAccessEventIdException;
use App\Interview\Domain\Exception\InvalidInterviewAccessIdException;
use App\Interview\Domain\Exception\InvalidInterviewAccessSessionIdException;
use App\Interview\Domain\Exception\InvalidInterviewEntryIdException;
use App\Interview\Domain\Exception\InvalidInterviewIdException;
use App\Interview\Domain\Exception\InvalidInterviewPeriodException;
use App\Interview\Domain\Exception\TooManyUnlockAttemptsException;
use App\Interview\Infrastructure\Problem\InterviewProblemType;
use App\Shared\Infrastructure\Resolver\HttpHeadersAwareProblemInterface;
use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 85)]
final readonly class InterviewDomainExceptionResolver implements ProblemResolverInterface, HttpHeadersAwareProblemInterface
{
    /** @var array<class-string<\Throwable>, InterviewProblemType> */
    private const array EXCEPTION_MAP = [
        InvalidCollaboratorIdException::class => InterviewProblemType::InvalidCollaboratorId,
        InvalidInterviewIdException::class => InterviewProblemType::InvalidInterviewId,
        InvalidInterviewEntryIdException::class => InterviewProblemType::InvalidInterviewEntryId,
        InvalidInterviewAccessIdException::class => InterviewProblemType::InvalidInterviewAccessId,
        InvalidInterviewAccessEventIdException::class => InterviewProblemType::InvalidInterviewAccessEventId,
        InvalidInterviewAccessSessionIdException::class => InterviewProblemType::InvalidInterviewAccessSessionId,
        InvalidCollaboratorProfileException::class => InterviewProblemType::InvalidCollaboratorProfile,
        CollaboratorNotFoundException::class => InterviewProblemType::CollaboratorNotFound,
        InterviewNotFoundException::class => InterviewProblemType::InterviewNotFound,
        InterviewEntryNotFoundException::class => InterviewProblemType::InterviewEntryNotFound,
        CollaboratorNameAlreadyExistsException::class => InterviewProblemType::CollaboratorNameAlreadyExists,
        InterviewAlreadyExistsForPeriodException::class => InterviewProblemType::InterviewAlreadyExistsForPeriod,
        InterviewAccessNotActiveException::class => InterviewProblemType::InterviewAccessNotActive,
        InterviewAccessAlreadyExistsException::class => InterviewProblemType::InterviewAccessAlreadyExists,
        InterviewNotEditableException::class => InterviewProblemType::InterviewNotEditable,
        InvalidCollaboratorNameException::class => InterviewProblemType::InvalidCollaboratorName,
        InvalidInterviewPeriodException::class => InterviewProblemType::InvalidInterviewPeriod,
        InvalidAccessPasswordException::class => InterviewProblemType::InvalidAccessPassword,
        InvalidAccessExpirationException::class => InterviewProblemType::InvalidAccessExpiration,
    ];

    public function __construct(
        private ProblemTypeCatalog $catalog,
    ) {
    }

    public function supports(\Throwable $throwable): bool
    {
        return isset(self::EXCEPTION_MAP[$throwable::class])
            || $throwable instanceof InterviewAccessAuthenticationFailedException
            || $throwable instanceof TooManyUnlockAttemptsException;
    }

    public function resolve(\Throwable $throwable, string $instance): ProblemDetails
    {
        if ($throwable instanceof InterviewAccessAuthenticationFailedException) {
            $type = ProblemType::Unauthorized;

            return new ProblemDetails(
                type: $this->catalog->typeUri($type),
                title: $type->title(),
                status: $type->status(),
                code: $type->code(),
                detail: 'Authentication failed.',
                instance: $instance,
            );
        }

        if ($throwable instanceof TooManyUnlockAttemptsException) {
            $type = ProblemType::TooManyRequests;

            return new ProblemDetails(
                type: $this->catalog->typeUri($type),
                title: $type->title(),
                status: $type->status(),
                code: $type->code(),
                detail: $throwable->getMessage(),
                instance: $instance,
            );
        }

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

    public function resolveHeaders(\Throwable $throwable): array
    {
        if ($throwable instanceof TooManyUnlockAttemptsException) {
            return ['Retry-After' => (string) $throwable->retryAfterSeconds];
        }

        return [];
    }
}
