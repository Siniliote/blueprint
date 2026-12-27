<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionCatalog;
use App\Shared\Domain\Security\SecurityScopeInterface;
use App\Shared\Infrastructure\Http\ProblemDetailsNormalizer;
use App\Shared\Infrastructure\Security\ExternalPermissionDecoder;
use App\Shared\Infrastructure\Security\HeaderApiAuthenticator;
use App\Shared\Infrastructure\Security\ProblemAuthenticationEntryPoint;
use App\Shared\Infrastructure\Security\SecurityScopeDecoderInterface;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Shared\Problem\ProblemDetails;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use App\Shared\Problem\ProblemTypeCatalog;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TenantSecurityScope;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNode;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNodeProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class HeaderApiAuthenticatorTest extends TestCase
{
    public function testSupportsReturnsTrueOnlyWhenSubjectHeaderIsPresent(): void
    {
        $authenticator = $this->createAuthenticator();

        self::assertFalse($authenticator->supports(Request::create('/api/users/search', 'POST')));

        $request = Request::create('/api/users/search', 'POST');
        $request->headers->set(HeaderApiAuthenticator::SUBJECT_HEADER, 'admin@example.com');
        self::assertTrue($authenticator->supports($request));
    }

    public function testAuthenticateCreatesSecurityUserWithDecodedPermissionsAndScopes(): void
    {
        $tenantDecoder = new class implements SecurityScopeDecoderInterface {
            public function decode(Request $request): ?SecurityScopeInterface
            {
                $tenant = $request->headers->get('X-Auth-Tenant');

                return null !== $tenant && '' !== trim($tenant)
                    ? new TenantSecurityScope(trim($tenant))
                    : null;
            }
        };

        $nullDecoder = new class implements SecurityScopeDecoderInterface {
            public function decode(Request $request): ?SecurityScopeInterface
            {
                return null;
            }
        };

        $authenticator = $this->createAuthenticator([$tenantDecoder, $nullDecoder]);

        $request = Request::create('/api/users/search', 'POST');
        $request->headers->set(HeaderApiAuthenticator::SUBJECT_HEADER, '  tenant@acme.test  ');
        $request->headers->set(HeaderApiAuthenticator::PERMISSIONS_HEADER, 'order:read, unknown:action');
        $request->headers->set('X-Auth-Tenant', '  acme  ');

        $passport = $authenticator->authenticate($request);
        self::assertInstanceOf(SelfValidatingPassport::class, $passport);

        $badge = $passport->getBadge(UserBadge::class);
        self::assertInstanceOf(UserBadge::class, $badge);

        $user = $badge->getUser();
        self::assertInstanceOf(SecurityUser::class, $user);
        self::assertSame('tenant@acme.test', $user->getUserIdentifier());
        self::assertSame(['ROLE_USER'], $user->getRoles());

        $subject = $user->toAuthenticatedSubject();
        self::assertSame('tenant@acme.test', $subject->identifier);
        self::assertTrue($subject->permissions->has(new Permission(TestPermissionNode::Order, Action::Read)));
        self::assertCount(1, $subject->permissions->all());

        $tenantScope = $subject->scopes->get(TenantSecurityScope::class);
        self::assertInstanceOf(TenantSecurityScope::class, $tenantScope);
        self::assertSame('acme', $tenantScope->tenantId);
    }

    public function testAuthenticateProducesEmptyPermissionsAndScopesWhenOptionalHeadersAreAbsent(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = Request::create('/api/users/search', 'POST');
        $request->headers->set(HeaderApiAuthenticator::SUBJECT_HEADER, 'admin@example.com');

        $passport = $authenticator->authenticate($request);
        $badge = $passport->getBadge(UserBadge::class);
        self::assertInstanceOf(UserBadge::class, $badge);

        $user = $badge->getUser();
        self::assertInstanceOf(SecurityUser::class, $user);

        $subject = $user->toAuthenticatedSubject();
        self::assertTrue($subject->permissions->isEmpty());
        self::assertTrue($subject->scopes->isEmpty());
    }

    public function testAuthenticateThrowsWhenSubjectHeaderIsBlank(): void
    {
        $authenticator = $this->createAuthenticator();

        $request = Request::create('/api/users/search', 'POST');
        $request->headers->set(HeaderApiAuthenticator::SUBJECT_HEADER, '   ');

        $this->expectException(CustomUserMessageAuthenticationException::class);

        $authenticator->authenticate($request);
    }

    public function testOnAuthenticationSuccessReturnsNull(): void
    {
        $authenticator = $this->createAuthenticator();
        $token = self::createStub(TokenInterface::class);

        self::assertNull($authenticator->onAuthenticationSuccess(Request::create('/api/users/search', 'POST'), $token, 'main'));
    }

    public function testOnAuthenticationFailureDelegatesToEntryPoint(): void
    {
        $authenticator = $this->createAuthenticator();
        $response = $authenticator->onAuthenticationFailure(
            Request::create('/api/users/search', 'POST'),
            new CustomUserMessageAuthenticationException('Invalid subject.'),
        );

        self::assertSame(401, $response->getStatusCode());
        self::assertSame(ProblemDetails::CONTENT_TYPE, $response->headers->get('Content-Type'));
    }

    /**
     * @param iterable<SecurityScopeDecoderInterface> $scopeDecoders
     */
    private function createAuthenticator(iterable $scopeDecoders = []): HeaderApiAuthenticator
    {
        $catalog = new PermissionCatalog([
            new TestPermissionNodeProvider(),
        ]);

        return new HeaderApiAuthenticator(
            new ProblemAuthenticationEntryPoint(
                new ProblemInstanceIdGenerator(),
                new ProblemTypeCatalog('https://api.example.com'),
                new ProblemDetailsNormalizer(),
            ),
            new ExternalPermissionDecoder($catalog),
            $scopeDecoders,
        );
    }
}
