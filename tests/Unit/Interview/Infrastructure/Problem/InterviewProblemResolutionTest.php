<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\Problem;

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
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Interview\Infrastructure\Problem\InterviewProblemType;
use App\Interview\Infrastructure\Problem\InterviewProblemTypeProvider;
use App\Interview\Infrastructure\Resolver\InterviewDomainExceptionResolver;
use App\Shared\Problem\ProblemTypeCatalog;
use App\Shared\Problem\SharedProblemTypeProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InterviewProblemResolutionTest extends TestCase
{
    public function testProviderExposesAllNineteenProblemTypes(): void
    {
        $provider = new InterviewProblemTypeProvider();
        $types = $provider->provide();

        self::assertCount(19, $types);
        self::assertSame(InterviewProblemType::cases(), $types);
    }

    #[DataProvider('provideAllDomainExceptions')]
    public function testResolverMapsEveryInterviewDomainException(
        \Throwable $exception,
        InterviewProblemType $expectedType,
        int $expectedStatus,
        string $expectedSlug,
        string $expectedCode,
        string $expectedTitle,
    ): void {
        $catalog = new ProblemTypeCatalog('https://api.example.test', [new InterviewProblemTypeProvider()]);
        $resolver = new InterviewDomainExceptionResolver($catalog);

        self::assertSame($expectedStatus, $expectedType->status());
        self::assertSame($expectedSlug, $expectedType->slug());
        self::assertSame($expectedCode, $expectedType->code());
        self::assertSame($expectedTitle, $expectedType->title());
        self::assertNotSame('', $expectedType->description());

        self::assertTrue($resolver->supports($exception));

        $instance = 'urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';
        $problem = $resolver->resolve($exception, $instance);

        self::assertSame('https://api.example.test/problems/'.$expectedSlug, $problem->type);
        self::assertSame($expectedTitle, $problem->title);
        self::assertSame($expectedStatus, $problem->status);
        self::assertSame($expectedCode, $problem->code);
        self::assertSame($exception->getMessage(), $problem->detail);
        self::assertSame($instance, $problem->instance);
    }

    /**
     * @return iterable<string, array{\Throwable, InterviewProblemType, int, string, string, string}>
     */
    public static function provideAllDomainExceptions(): iterable
    {
        yield 'InvalidCollaboratorIdException' => [
            InvalidCollaboratorIdException::fromString('bad-id'),
            InterviewProblemType::InvalidCollaboratorId,
            400,
            'invalid-collaborator-id',
            'invalid_collaborator_id',
            'Invalid Collaborator ID',
        ];

        yield 'InvalidInterviewIdException' => [
            InvalidInterviewIdException::fromString('bad-id'),
            InterviewProblemType::InvalidInterviewId,
            400,
            'invalid-interview-id',
            'invalid_interview_id',
            'Invalid Interview ID',
        ];

        yield 'InvalidInterviewEntryIdException' => [
            InvalidInterviewEntryIdException::fromString('bad-id'),
            InterviewProblemType::InvalidInterviewEntryId,
            400,
            'invalid-interview-entry-id',
            'invalid_interview_entry_id',
            'Invalid Interview Entry ID',
        ];

        yield 'InvalidCollaboratorProfileException' => [
            InvalidCollaboratorProfileException::fromString('ALL'),
            InterviewProblemType::InvalidCollaboratorProfile,
            400,
            'invalid-collaborator-profile',
            'invalid_collaborator_profile',
            'Invalid Collaborator Profile',
        ];

        yield 'CollaboratorNotFoundException' => [
            CollaboratorNotFoundException::withId(CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01')),
            InterviewProblemType::CollaboratorNotFound,
            404,
            'collaborator-not-found',
            'collaborator_not_found',
            'Collaborator Not Found',
        ];

        yield 'InterviewNotFoundException' => [
            InterviewNotFoundException::withId(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02')),
            InterviewProblemType::InterviewNotFound,
            404,
            'interview-not-found',
            'interview_not_found',
            'Interview Not Found',
        ];

        yield 'CollaboratorNameAlreadyExistsException' => [
            CollaboratorNameAlreadyExistsException::withName(CollaboratorName::fromString('Alice Martin')),
            InterviewProblemType::CollaboratorNameAlreadyExists,
            409,
            'collaborator-name-already-exists',
            'collaborator_name_already_exists',
            'Collaborator Name Already Exists',
        ];

        yield 'InterviewAlreadyExistsForPeriodException' => [
            InterviewAlreadyExistsForPeriodException::forCollaboratorAndPeriod(
                CollaboratorId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b01'),
                InterviewPeriod::fromString('S1 2026'),
            ),
            InterviewProblemType::InterviewAlreadyExistsForPeriod,
            409,
            'interview-already-exists-for-period',
            'interview_already_exists_for_period',
            'Interview Already Exists For Period',
        ];

        yield 'InvalidCollaboratorNameException' => [
            InvalidCollaboratorNameException::empty(),
            InterviewProblemType::InvalidCollaboratorName,
            422,
            'invalid-collaborator-name',
            'invalid_collaborator_name',
            'Invalid Collaborator Name',
        ];

        yield 'InvalidInterviewPeriodException' => [
            InvalidInterviewPeriodException::empty(),
            InterviewProblemType::InvalidInterviewPeriod,
            422,
            'invalid-interview-period',
            'invalid_interview_period',
            'Invalid Interview Period',
        ];

        yield 'InvalidInterviewAccessIdException' => [
            InvalidInterviewAccessIdException::fromString('bad-id'),
            InterviewProblemType::InvalidInterviewAccessId,
            400,
            'invalid-interview-access-id',
            'invalid_interview_access_id',
            'Invalid Interview Access ID',
        ];

        yield 'InvalidInterviewAccessEventIdException' => [
            InvalidInterviewAccessEventIdException::fromString('bad-id'),
            InterviewProblemType::InvalidInterviewAccessEventId,
            400,
            'invalid-interview-access-event-id',
            'invalid_interview_access_event_id',
            'Invalid Interview Access Event ID',
        ];

        yield 'InterviewAccessNotActiveException' => [
            InterviewAccessNotActiveException::forInterview(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02')),
            InterviewProblemType::InterviewAccessNotActive,
            409,
            'interview-access-not-active',
            'interview_access_not_active',
            'Interview Access Not Active',
        ];

        yield 'InterviewAccessAlreadyExistsException' => [
            InterviewAccessAlreadyExistsException::forInterview(InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02')),
            InterviewProblemType::InterviewAccessAlreadyExists,
            409,
            'interview-access-already-exists',
            'interview_access_already_exists',
            'Interview Access Already Exists',
        ];

        yield 'InvalidAccessPasswordException' => [
            InvalidAccessPasswordException::empty(),
            InterviewProblemType::InvalidAccessPassword,
            422,
            'invalid-access-password',
            'invalid_access_password',
            'Invalid Access Password',
        ];

        yield 'InvalidAccessExpirationException' => [
            InvalidAccessExpirationException::mustBeInFuture(
                new \DateTimeImmutable('2026-03-01T09:00:00+00:00'),
                new \DateTimeImmutable('2026-03-01T10:00:00+00:00'),
            ),
            InterviewProblemType::InvalidAccessExpiration,
            422,
            'invalid-access-expiration',
            'invalid_access_expiration',
            'Invalid Access Expiration',
        ];

        yield 'InvalidInterviewAccessSessionIdException' => [
            InvalidInterviewAccessSessionIdException::fromString('bad-id'),
            InterviewProblemType::InvalidInterviewAccessSessionId,
            400,
            'invalid-interview-access-session-id',
            'invalid_interview_access_session_id',
            'Invalid Interview Access Session ID',
        ];

        yield 'InterviewEntryNotFoundException' => [
            InterviewEntryNotFoundException::withId(InterviewQuestionEntryId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b03')),
            InterviewProblemType::InterviewEntryNotFound,
            404,
            'interview-entry-not-found',
            'interview_entry_not_found',
            'Interview Entry Not Found',
        ];

        yield 'InterviewNotEditableException' => [
            InterviewNotEditableException::withStatus(
                InterviewId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b02'),
                InterviewStatus::CLOSED,
            ),
            InterviewProblemType::InterviewNotEditable,
            409,
            'interview-not-editable',
            'interview_not_editable',
            'Interview Not Editable',
        ];
    }

    public function testResolverMapsNeutral401AndRateLimited429WithRetryAfterHeader(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.test', [
            new SharedProblemTypeProvider(),
            new InterviewProblemTypeProvider(),
        ]);
        $resolver = new InterviewDomainExceptionResolver($catalog);
        $instance = 'urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b99';

        $authFailed = InterviewAccessAuthenticationFailedException::invalidCredentials();
        self::assertTrue($resolver->supports($authFailed));
        $authProblem = $resolver->resolve($authFailed, $instance);
        self::assertSame(401, $authProblem->status);
        self::assertSame('unauthorized', $authProblem->code);
        self::assertSame('Authentication failed.', $authProblem->detail);
        self::assertSame([], $resolver->resolveHeaders($authFailed));

        $tooMany = TooManyUnlockAttemptsException::retryAfter(420);
        self::assertTrue($resolver->supports($tooMany));
        $tooManyProblem = $resolver->resolve($tooMany, $instance);
        self::assertSame(429, $tooManyProblem->status);
        self::assertSame('too_many_requests', $tooManyProblem->code);
        self::assertSame('https://api.example.test/problems/too-many-requests', $tooManyProblem->type);
        self::assertSame(['Retry-After' => '420'], $resolver->resolveHeaders($tooMany));
    }

    public function testResolverDoesNotSupportUnhandledExceptions(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.test', [new InterviewProblemTypeProvider()]);
        $resolver = new InterviewDomainExceptionResolver($catalog);

        self::assertFalse($resolver->supports(new \RuntimeException('boom')));
        self::assertFalse($resolver->supports(new \DomainException('generic')));
        self::assertFalse($resolver->supports(new \InvalidArgumentException('invalid')));
    }
}
