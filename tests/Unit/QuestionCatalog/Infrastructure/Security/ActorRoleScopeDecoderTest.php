<?php

declare(strict_types=1);

namespace App\Tests\Unit\QuestionCatalog\Infrastructure\Security;

use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\QuestionCatalog\Infrastructure\Security\ActorRoleScopeDecoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class ActorRoleScopeDecoderTest extends TestCase
{
    public function testReturnsNullWhenHeaderIsMissing(): void
    {
        $decoder = new ActorRoleScopeDecoder();

        self::assertNull($decoder->decode(new Request()));
    }

    #[DataProvider('provideValidRoleHeaders')]
    public function testDecodesValidActorRoleHeaders(string $headerValue, ActorRole $expectedRole): void
    {
        $decoder = new ActorRoleScopeDecoder();
        $request = new Request(server: ['HTTP_X_AUTH_ROLE' => $headerValue]);

        $scope = $decoder->decode($request);

        self::assertInstanceOf(ActorRoleScope::class, $scope);
        self::assertSame($expectedRole, $scope->role());
    }

    /**
     * @return iterable<string, array{string, ActorRole}>
     */
    public static function provideValidRoleHeaders(): iterable
    {
        yield 'LEAD' => ['LEAD', ActorRole::LEAD];
        yield 'COLLABORATOR' => ['COLLABORATOR', ActorRole::COLLABORATOR];
        yield 'CTO' => ['CTO', ActorRole::CTO];
    }

    #[DataProvider('provideInvalidRoleHeaders')]
    public function testRejectsInvalidSingleHeaderValueFailClosed(string $headerValue): void
    {
        $decoder = new ActorRoleScopeDecoder();
        $request = new Request(server: ['HTTP_X_AUTH_ROLE' => $headerValue]);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Invalid authentication actor role scope.');

        $decoder->decode($request);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidRoleHeaders(): iterable
    {
        yield 'empty string' => [''];
        yield 'whitespace only' => ['   '];
        yield 'padded LEAD' => [' LEAD '];
        yield 'lowercase lead' => ['lead'];
        yield 'lowercase collaborator' => ['collaborator'];
        yield 'lowercase cto' => ['cto'];
        yield 'unknown role ADMIN' => ['ADMIN'];
        yield 'comma-separated roles' => ['LEAD,CTO'];
    }

    public function testRejectsMultiValueHeaderFailClosed(): void
    {
        $decoder = new ActorRoleScopeDecoder();
        $request = new Request();
        $request->headers->set(ActorRoleScopeDecoder::HEADER, ['LEAD', 'CTO']);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Invalid authentication actor role scope.');

        $decoder->decode($request);
    }

    public function testRejectsDuplicateLeadHeaderValuesFailClosed(): void
    {
        $decoder = new ActorRoleScopeDecoder();
        $request = new Request();
        $request->headers->set(ActorRoleScopeDecoder::HEADER, ['LEAD', 'LEAD']);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Invalid authentication actor role scope.');

        $decoder->decode($request);
    }
}
