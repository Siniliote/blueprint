<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Infrastructure\Http\ProblemDetailsNormalizer;
use App\Shared\Infrastructure\Http\ProblemInstanceListener;
use App\Shared\Infrastructure\Security\ProblemAuthenticationEntryPoint;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use App\Shared\Problem\ProblemTypeCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class ProblemAuthenticationEntryPointTest extends TestCase
{
    public function testItReturnsUnauthorizedProblemDetailsResponse(): void
    {
        $entryPoint = new ProblemAuthenticationEntryPoint(
            new ProblemInstanceIdGenerator(),
            new ProblemTypeCatalog('https://api.example.com'),
            new ProblemDetailsNormalizer(),
        );

        $request = Request::create('/api/users/search', 'POST');
        $response = $entryPoint->start($request, new AuthenticationException('Missing credentials'));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame(ProblemDetails::CONTENT_TYPE, $response->headers->get('Content-Type'));
        self::assertInstanceOf(ProblemDetails::class, $request->attributes->get(ProblemInstanceListener::PROBLEM_ATTRIBUTE));

        $content = $response->getContent();
        self::assertIsString($content);

        /** @var array<string, mixed> $payload */
        $payload = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('https://api.example.com/problems/unauthorized', $payload['type']);
        self::assertSame('Unauthorized', $payload['title']);
        self::assertSame(401, $payload['status']);
        self::assertSame('unauthorized', $payload['code']);
        self::assertIsString($payload['instance']);
        self::assertStringStartsWith('urn:uuid:', $payload['instance']);
    }
}
