<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\ProblemDetailsNormalizer;
use App\Shared\Infrastructure\Http\ProblemInstanceListener;
use App\Shared\Infrastructure\Resolver\ChainProblemResolver;
use App\Shared\Infrastructure\Resolver\FallbackResolver;
use App\Shared\Infrastructure\Resolver\HttpExceptionResolver;
use App\Shared\Infrastructure\Resolver\HttpHeadersAwareProblemInterface;
use App\Shared\Infrastructure\Resolver\ProblemResolverInterface;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ProblemInstanceListenerTest extends TestCase
{
    public function testItLogsServerErrorWithProblemInstanceAndContext(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.com');
        $resolver = new ChainProblemResolver(
            resolvers: [new HttpExceptionResolver($catalog)],
            fallbackResolver: new FallbackResolver($catalog),
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('error')
            ->with(
                self::stringContains('Unhandled API exception [urn:uuid:'),
                self::callback(static fn (array $context): bool => 'about:blank' === $context['problem.type']
                    && 'internal_server_error' === $context['problem.code']
                    && 500 === $context['problem.status']
                    && \is_string($context['problem.instance'])
                    && str_starts_with($context['problem.instance'], 'urn:uuid:')
                    && $context['exception'] instanceof \RuntimeException),
            );

        $listener = new ProblemInstanceListener(
            new ProblemInstanceIdGenerator(),
            $resolver,
            new ProblemDetailsNormalizer(),
            $logger,
        );

        $kernel = self::createStub(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, Request::create('/api/users'), HttpKernelInterface::MAIN_REQUEST, new \RuntimeException('DB down'));

        $listener($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(500, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    public function testItLogsClientErrorAsInfo(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.com');
        $resolver = new ChainProblemResolver(
            resolvers: [new HttpExceptionResolver($catalog)],
            fallbackResolver: new FallbackResolver($catalog),
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('info')
            ->with(
                self::stringContains('(resource_not_found)'),
                self::callback(static fn (array $context): bool => 404 === $context['problem.status']),
            );

        $listener = new ProblemInstanceListener(
            new ProblemInstanceIdGenerator(),
            $resolver,
            new ProblemDetailsNormalizer(),
            $logger,
        );

        $kernel = self::createStub(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, Request::create('/api/missing'), HttpKernelInterface::MAIN_REQUEST, new NotFoundHttpException());

        $listener($event);

        self::assertSame(404, $event->getResponse()?->getStatusCode());
    }

    public function testItIgnoresSubRequestsAndNonApiPaths(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.com');
        $resolver = new ChainProblemResolver(
            resolvers: [new HttpExceptionResolver($catalog)],
            fallbackResolver: new FallbackResolver($catalog),
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $logger->expects(self::never())->method('info');

        $listener = new ProblemInstanceListener(
            new ProblemInstanceIdGenerator(),
            $resolver,
            new ProblemDetailsNormalizer(),
            $logger,
        );

        $kernel = self::createStub(HttpKernelInterface::class);

        $subRequestEvent = new ExceptionEvent($kernel, Request::create('/api/users'), HttpKernelInterface::SUB_REQUEST, new NotFoundHttpException());
        $listener($subRequestEvent);
        self::assertNull($subRequestEvent->getResponse());

        $nonApiEvent = new ExceptionEvent($kernel, Request::create('/api-docs'), HttpKernelInterface::MAIN_REQUEST, new NotFoundHttpException());
        $listener($nonApiEvent);
        self::assertNull($nonApiEvent->getResponse());
    }

    public function testItPropagatesResolverHeadersAndEnforcesProblemContentType(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.com');
        $rateLimitResolver = new class($catalog) implements ProblemResolverInterface, HttpHeadersAwareProblemInterface {
            public function __construct(private readonly ProblemTypeCatalog $catalog)
            {
            }

            public function supports(\Throwable $throwable): bool
            {
                return $throwable instanceof \DomainException;
            }

            public function resolve(\Throwable $throwable, string $instance): ProblemDetails
            {
                return new ProblemDetails(
                    type: $this->catalog->typeUri(ProblemType::TooManyRequests),
                    title: ProblemType::TooManyRequests->title(),
                    status: ProblemType::TooManyRequests->status(),
                    code: ProblemType::TooManyRequests->code(),
                    detail: 'Too many failed attempts.',
                    instance: $instance,
                );
            }

            public function resolveHeaders(\Throwable $throwable): array
            {
                return [
                    'Retry-After' => '300',
                    'Content-Type' => 'text/plain',
                ];
            }
        };

        $resolver = new ChainProblemResolver(
            resolvers: [$rateLimitResolver],
            fallbackResolver: new FallbackResolver($catalog),
        );

        $listener = new ProblemInstanceListener(
            new ProblemInstanceIdGenerator(),
            $resolver,
            new ProblemDetailsNormalizer(),
        );

        $kernel = self::createStub(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, Request::create('/api/interviews/unlock'), HttpKernelInterface::MAIN_REQUEST, new \DomainException('Blocked'));

        $listener($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(429, $response->getStatusCode());
        self::assertSame('300', $response->headers->get('Retry-After'));
        self::assertSame(ProblemDetails::CONTENT_TYPE, $response->headers->get('Content-Type'));
    }
}
