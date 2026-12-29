<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Resolver;

use App\Interview\Domain\Exception\CollaboratorNameAlreadyExistsException;
use App\Interview\Domain\Exception\CollaboratorNotFoundException;
use App\Interview\Domain\Exception\InterviewAccessAlreadyExistsException;
use App\Interview\Domain\Exception\InterviewAccessNotActiveException;
use App\Interview\Domain\Exception\InterviewAlreadyExistsForPeriodException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Exception\InvalidAccessExpirationException;
use App\Interview\Domain\Exception\InvalidAccessPasswordException;
use App\Interview\Domain\Exception\InvalidCollaboratorIdException;
use App\Interview\Domain\Exception\InvalidCollaboratorNameException;
use App\Interview\Domain\Exception\InvalidCollaboratorProfileException;
use App\Interview\Domain\Exception\InvalidInterviewAccessEventIdException;
use App\Interview\Domain\Exception\InvalidInterviewAccessIdException;
use App\Interview\Domain\Exception\InvalidInterviewEntryIdException;
use App\Interview\Domain\Exception\InvalidInterviewIdException;
use App\Interview\Domain\Exception\InvalidInterviewPeriodException;
use App\Interview\Infrastructure\Problem\InterviewProblemType;
use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemTypeCatalog;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(priority: 85)]
final readonly class InterviewDomainExceptionResolver implements ProblemResolverInterface
{
    /** @var array<class-string<\Throwable>, InterviewProblemType> */
    private const array EXCEPTION_MAP = [
        InvalidCollaboratorIdException::class => InterviewProblemType::InvalidCollaboratorId,
        InvalidInterviewIdException::class => InterviewProblemType::InvalidInterviewId,
        InvalidInterviewEntryIdException::class => InterviewProblemType::InvalidInterviewEntryId,
        InvalidInterviewAccessIdException::class => InterviewProblemType::InvalidInterviewAccessId,
        InvalidInterviewAccessEventIdException::class => InterviewProblemType::InvalidInterviewAccessEventId,
        InvalidCollaboratorProfileException::class => InterviewProblemType::InvalidCollaboratorProfile,
        CollaboratorNotFoundException::class => InterviewProblemType::CollaboratorNotFound,
        InterviewNotFoundException::class => InterviewProblemType::InterviewNotFound,
        CollaboratorNameAlreadyExistsException::class => InterviewProblemType::CollaboratorNameAlreadyExists,
        InterviewAlreadyExistsForPeriodException::class => InterviewProblemType::InterviewAlreadyExistsForPeriod,
        InterviewAccessNotActiveException::class => InterviewProblemType::InterviewAccessNotActive,
        InterviewAccessAlreadyExistsException::class => InterviewProblemType::InterviewAccessAlreadyExists,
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
