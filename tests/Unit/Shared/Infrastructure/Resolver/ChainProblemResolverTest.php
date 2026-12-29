<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Domain\Exception\ValidationException;
use App\Shared\Domain\Security\Decision;
use App\Shared\Domain\Security\DecisionAxis;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Infrastructure\Resolver\ChainProblemResolver;
use App\Shared\Infrastructure\Resolver\DomainExceptionResolver;
use App\Shared\Infrastructure\Resolver\FallbackResolver;
use App\Shared\Infrastructure\Resolver\HttpExceptionResolver;
use App\Shared\Infrastructure\Resolver\HttpHeadersAwareProblemInterface;
use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Infrastructure\Resolver\UniqueConstraintViolationResolver;
use App\Shared\Infrastructure\Resolver\ValidationFailedResolver;
use App\Shared\Infrastructure\Validation\PropertyPathToJsonPointer;
use App\Shared\Infrastructure\Validation\ViolationsToErrorsMapper;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use App\Shared\Problem\SharedProblemTypeProvider;
use App\Shared\Utility\Result;
use App\User\Domain\Exception\UserNotFoundException;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use App\User\Infrastructure\Problem\UserProblemTypeProvider;
use App\User\Infrastructure\Resolver\UserDomainExceptionResolver;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

final class ChainProblemResolverTest extends TestCase
{
    public function testItResolvesDomainHttpAndFallbackSafely(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.com', [
            new SharedProblemTypeProvider(),
            new UserProblemTypeProvider(),
        ]);
        $pointerConverter = new PropertyPathToJsonPointer();
        $chain = new ChainProblemResolver(
            resolvers: [
                new ValidationFailedResolver($catalog, new ViolationsToErrorsMapper($pointerConverter)),
                new UserDomainExceptionResolver($catalog),
                new DomainExceptionResolver($catalog, $pointerConverter),
                new UniqueConstraintViolationResolver($catalog),
                new HttpExceptionResolver($catalog),
            ],
            fallbackResolver: new FallbackResolver($catalog),
        );

        $instance = 'urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a';

        // Domain exception populates detail
        $domainProblem = $chain->resolve(
            UserNotFoundException::withId(UserId::fromString('01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a')),
            $instance,
        );
        self::assertSame(404, $domainProblem->status);
        self::assertSame('user_not_found', $domainProblem->code);
        self::assertSame('https://api.example.com/problems/user-not-found', $domainProblem->type);
        self::assertNotNull($domainProblem->detail);

        // Notification Pattern: Result::combine() -> ValidationException -> RFC 9457 422 with JSON pointers
        $combined = Result::combine([
            'id' => UserId::create('not-a-uuid'),
            'email' => Email::create('not-an-email'),
        ]);
        self::assertTrue($combined->isFailure());
        $validationProblem = $chain->resolve(ValidationException::fromErrors($combined->error()), $instance);
        self::assertSame(422, $validationProblem->status);
        self::assertSame('validation_failed', $validationProblem->code);
        self::assertCount(2, $validationProblem->errors);
        self::assertSame('/id', $validationProblem->errors[0]->pointer);
        self::assertSame('/email', $validationProblem->errors[1]->pointer);

        // HTTP technical exception does not leak internal message
        $httpProblem = $chain->resolve(new NotFoundHttpException('Internal route detail'), $instance);
        self::assertSame(404, $httpProblem->status);
        self::assertSame('resource_not_found', $httpProblem->code);
        self::assertNull($httpProblem->detail);

        // 415 Unsupported Media Type maps to its cataloged problem type
        $unsupportedMediaProblem = $chain->resolve(new UnsupportedMediaTypeHttpException('text/plain'), $instance);
        self::assertSame(415, $unsupportedMediaProblem->status);
        self::assertSame('unsupported_media_type', $unsupportedMediaProblem->code);
        self::assertSame('Unsupported Media Type', $unsupportedMediaProblem->title);
        self::assertNull($unsupportedMediaProblem->detail);

        // 429 Too Many Requests maps to its cataloged problem type
        $rateLimitProblem = $chain->resolve(new TooManyRequestsHttpException(60, 'Rate limit exceeded'), $instance);
        self::assertSame(429, $rateLimitProblem->status);
        self::assertSame('https://api.example.com/problems/too-many-requests', $rateLimitProblem->type);
        self::assertSame('Too Many Requests', $rateLimitProblem->title);
        self::assertSame('too_many_requests', $rateLimitProblem->code);
        self::assertNull($rateLimitProblem->detail);

        // Unmapped 4xx (e.g. 418) falls back to about:blank + client_error, never internal_server_error
        $unmappedClientProblem = $chain->resolve(new HttpException(418, "I'm a teapot"), $instance);
        self::assertSame(418, $unmappedClientProblem->status);
        self::assertSame('about:blank', $unmappedClientProblem->type);
        self::assertSame("I'm a teapot", $unmappedClientProblem->title);
        self::assertSame('client_error', $unmappedClientProblem->code);
        self::assertNull($unmappedClientProblem->detail);

        // Unexpected technical exception falls back to about:blank with no detail
        $fallbackProblem = $chain->resolve(new \RuntimeException('SQLSTATE[08006] secret password'), $instance);
        self::assertSame(500, $fallbackProblem->status);
        self::assertSame('about:blank', $fallbackProblem->type);
        self::assertSame('internal_server_error', $fallbackProblem->code);
        self::assertNull($fallbackProblem->detail);

        // Concurrent DB unique constraint violation maps to 409 Conflict without leaking SQL details
        $driverException = self::createStub(DriverException::class);
        $uniqueProblem = $chain->resolve(
            new UniqueConstraintViolationException($driverException, null),
            $instance,
        );
        self::assertSame(409, $uniqueProblem->status);
        self::assertSame('https://api.example.com/problems/conflict', $uniqueProblem->type);
        self::assertSame('Conflict', $uniqueProblem->title);
        self::assertSame('conflict', $uniqueProblem->code);
        self::assertNull($uniqueProblem->detail);

        // Domain AccessDeniedException maps to 403 Forbidden without leaking internal decision reason
        $forbiddenProblem = $chain->resolve(
            AccessDeniedException::fromDecision(Decision::deny(DecisionAxis::Rbac, 'rbac.permission_missing')),
            $instance,
        );
        self::assertSame(403, $forbiddenProblem->status);
        self::assertSame('https://api.example.com/problems/forbidden', $forbiddenProblem->type);
        self::assertSame('Forbidden', $forbiddenProblem->title);
        self::assertSame('forbidden', $forbiddenProblem->code);
        self::assertNull($forbiddenProblem->detail);
    }

    public function testResolveHeadersReturnsHeadersFromFirstSupportingHeadersAwareResolverOnly(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.com', [
            new SharedProblemTypeProvider(),
        ]);

        $plainResolver = new class($catalog) implements ProblemResolverInterface {
            public function __construct(private readonly ProblemTypeCatalog $catalog)
            {
            }

            public function supports(\Throwable $throwable): bool
            {
                return $throwable instanceof \InvalidArgumentException;
            }

            public function resolve(\Throwable $throwable, string $instance): ProblemDetails
            {
                return new ProblemDetails(
                    type: $this->catalog->typeUri(ProblemType::BadRequest),
                    title: ProblemType::BadRequest->title(),
                    status: ProblemType::BadRequest->status(),
                    code: ProblemType::BadRequest->code(),
                    detail: $throwable->getMessage(),
                    instance: $instance,
                );
            }
        };

        $headersAwareResolver = new class($catalog) implements ProblemResolverInterface, HttpHeadersAwareProblemInterface {
            public function __construct(private readonly ProblemTypeCatalog $catalog)
            {
            }

            public function supports(\Throwable $throwable): bool
            {
                return $throwable instanceof \InvalidArgumentException || $throwable instanceof \DomainException;
            }

            public function resolve(\Throwable $throwable, string $instance): ProblemDetails
            {
                return new ProblemDetails(
                    type: $this->catalog->typeUri(ProblemType::TooManyRequests),
                    title: ProblemType::TooManyRequests->title(),
                    status: ProblemType::TooManyRequests->status(),
                    code: ProblemType::TooManyRequests->code(),
                    detail: $throwable->getMessage(),
                    instance: $instance,
                );
            }

            public function resolveHeaders(\Throwable $throwable): array
            {
                return ['Retry-After' => '900'];
            }
        };

        $chain = new ChainProblemResolver(
            resolvers: [$plainResolver, $headersAwareResolver],
            fallbackResolver: new FallbackResolver($catalog),
        );

        // First supporting resolver is plain -> returns empty headers (does not fall through)
        self::assertSame([], $chain->resolveHeaders(new \InvalidArgumentException('handled by plain')));

        // First supporting resolver implements HttpHeadersAwareProblemInterface -> returns its headers
        self::assertSame(['Retry-After' => '900'], $chain->resolveHeaders(new \DomainException('rate limited')));

        // Unmatched exception -> returns empty headers
        self::assertSame([], $chain->resolveHeaders(new \RuntimeException('unmatched')));
    }
}
