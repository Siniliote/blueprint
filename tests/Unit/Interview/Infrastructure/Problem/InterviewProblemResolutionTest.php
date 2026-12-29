<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\Problem;

use App\Interview\Domain\Exception\CollaboratorNameAlreadyExistsException;
use App\Interview\Domain\Exception\CollaboratorNotFoundException;
use App\Interview\Domain\Exception\InterviewAlreadyExistsForPeriodException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Exception\InvalidCollaboratorIdException;
use App\Interview\Domain\Exception\InvalidCollaboratorNameException;
use App\Interview\Domain\Exception\InvalidCollaboratorProfileException;
use App\Interview\Domain\Exception\InvalidInterviewEntryIdException;
use App\Interview\Domain\Exception\InvalidInterviewIdException;
use App\Interview\Domain\Exception\InvalidInterviewPeriodException;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Infrastructure\Problem\InterviewProblemType;
use App\Interview\Infrastructure\Problem\InterviewProblemTypeProvider;
use App\Interview\Infrastructure\Resolver\InterviewDomainExceptionResolver;
use App\Shared\Problem\ProblemTypeCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InterviewProblemResolutionTest extends TestCase
{
    public function testProviderExposesAllTenProblemTypes(): void
    {
        $provider = new InterviewProblemTypeProvider();
        $types = $provider->provide();

        self::assertCount(10, $types);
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
