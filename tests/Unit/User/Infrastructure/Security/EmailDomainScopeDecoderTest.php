<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Infrastructure\Security;

use App\User\Domain\Security\EmailDomainScope;
use App\User\Infrastructure\Security\EmailDomainScopeDecoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class EmailDomainScopeDecoderTest extends TestCase
{
    public function testReturnsNullWhenHeaderIsMissing(): void
    {
        $decoder = new EmailDomainScopeDecoder();

        self::assertNull($decoder->decode(new Request()));
    }

    #[DataProvider('provideBlankHeaders')]
    public function testRejectsPresentHeaderWhenBlankOrAtOnly(string $headerValue): void
    {
        $decoder = new EmailDomainScopeDecoder();
        $request = new Request(server: ['HTTP_X_AUTH_EMAIL_DOMAIN' => $headerValue]);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Invalid authentication email domain scope.');

        $decoder->decode($request);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBlankHeaders(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'at sign only' => ['@'];
    }

    public function testDecodesAndNormalizesEmailDomainHeader(): void
    {
        $decoder = new EmailDomainScopeDecoder();
        $request = new Request(server: ['HTTP_X_AUTH_EMAIL_DOMAIN' => '  @Acme.TEST  ']);

        $scope = $decoder->decode($request);

        self::assertInstanceOf(EmailDomainScope::class, $scope);
        self::assertSame('acme.test', $scope->domain);
    }
}
