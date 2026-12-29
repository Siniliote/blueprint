<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Problem;

use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use App\Shared\Problem\ProblemType;
use App\Shared\Problem\ProblemTypeCatalog;
use App\Shared\Problem\SharedProblemTypeProvider;
use App\Shared\Problem\ValidationError;
use App\User\Infrastructure\Problem\UserProblemType;
use App\User\Infrastructure\Problem\UserProblemTypeProvider;
use PHPUnit\Framework\TestCase;

final class ProblemDetailsTest extends TestCase
{
    public function testItSerializesRfc9457ContractWithCodeAndErrors(): void
    {
        $problem = new ProblemDetails(
            type: 'https://localhost/problems/validation-failed',
            title: 'Validation Failed',
            status: 422,
            code: 'validation_failed',
            detail: 'One or more fields failed validation.',
            instance: 'urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a',
            errors: [
                new ValidationError('/email', 'Invalid email', 'invalid_email'),
            ],
        );

        self::assertSame([
            'type' => 'https://localhost/problems/validation-failed',
            'title' => 'Validation Failed',
            'status' => 422,
            'code' => 'validation_failed',
            'detail' => 'One or more fields failed validation.',
            'instance' => 'urn:uuid:01944c9b-2d4f-7b2a-9e21-8f2a1d3c4b5a',
            'errors' => [
                [
                    'pointer' => '/email',
                    'detail' => 'Invalid email',
                    'code' => 'invalid_email',
                ],
            ],
        ], $problem->toArray());
    }

    public function testCatalogBuildsUrisAndAboutBlankForGeneric(): void
    {
        $catalog = new ProblemTypeCatalog('https://api.example.com/', [
            new SharedProblemTypeProvider(),
            new UserProblemTypeProvider(),
        ]);

        self::assertSame('about:blank', $catalog->typeUri(ProblemType::Generic));
        self::assertSame('https://api.example.com/problems/user-not-found', $catalog->typeUri(UserProblemType::UserNotFound));
        self::assertSame(UserProblemType::UserNotFound, $catalog->findBySlug('user-not-found'));
        self::assertSame(ProblemType::ValidationFailed, $catalog->findBySlug('validation-failed'));
        self::assertSame(ProblemType::TooManyRequests, $catalog->findBySlug('too-many-requests'));
        self::assertSame(ProblemType::TooManyRequests, ProblemType::tryFromHttpStatus(429));
        self::assertSame(429, ProblemType::TooManyRequests->status());
        self::assertSame('too_many_requests', ProblemType::TooManyRequests->code());
        self::assertSame('Too Many Requests', ProblemType::TooManyRequests->title());
        self::assertNotSame('', ProblemType::TooManyRequests->description());
        self::assertSame('https://api.example.com/problems/too-many-requests', $catalog->typeUri(ProblemType::TooManyRequests));
        self::assertNull($catalog->findBySlug('non-existent'));
    }

    public function testInstanceIdGeneratorProducesUrnUuidV7(): void
    {
        $instance = (new ProblemInstanceIdGenerator())->generate();

        self::assertMatchesRegularExpression(
            '/^urn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $instance,
        );
    }
}
