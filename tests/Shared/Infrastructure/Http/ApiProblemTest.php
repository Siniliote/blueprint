<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\ApiProblem;
use PHPUnit\Framework\TestCase;

final class ApiProblemTest extends TestCase
{
    public function testItSerializesRfc9457FieldsAndExtensions(): void
    {
        $problem = new ApiProblem(
            title: 'Conflict',
            type: 'https://example.com/errors/email-conflict',
            status: 409,
            detail: 'Email already exists.',
            instance: '/api/users',
        );
        $problem['email'] = 'alice@example.com';

        $expected = [
            'type' => 'https://example.com/errors/email-conflict',
            'title' => 'Conflict',
            'status' => 409,
            'detail' => 'Email already exists.',
            'instance' => '/api/users',
            'email' => 'alice@example.com',
        ];

        self::assertSame($expected, $problem->toArray());
        self::assertSame($expected, json_decode($problem->asJson(), true, 512, \JSON_THROW_ON_ERROR));
        self::assertTrue(isset($problem['email']));
        self::assertSame('alice@example.com', $problem['email']);

        unset($problem['email']);
        self::assertFalse(isset($problem['email']));
    }

    public function testItUsesAboutBlankAsDefaultType(): void
    {
        $problem = new ApiProblem(title: 'Not Found', status: 404);

        self::assertSame('about:blank', $problem->getType());
        self::assertSame([
            'type' => 'about:blank',
            'title' => 'Not Found',
            'status' => 404,
        ], $problem->toArray());
    }

    public function testItRejectsOverwritingReservedKeysViaArrayAccess(): void
    {
        $problem = new ApiProblem(title: 'Bad Request', status: 400);

        $this->expectException(\InvalidArgumentException::class);
        $problem['status'] = 500;
    }
}
