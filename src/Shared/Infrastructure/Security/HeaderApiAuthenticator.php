<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\SecurityScopes;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class HeaderApiAuthenticator extends AbstractAuthenticator
{
    public const string SUBJECT_HEADER = 'X-Auth-Subject';
    public const string PERMISSIONS_HEADER = 'X-Auth-Permissions';

    /** @var list<SecurityScopeDecoderInterface> */
    private readonly array $scopeDecoders;

    /**
     * @param iterable<SecurityScopeDecoderInterface> $scopeDecoders
     */
    public function __construct(
        private readonly ProblemAuthenticationEntryPoint $entryPoint,
        private readonly ExternalPermissionDecoder $permissionDecoder,
        #[AutowireIterator('app.security_scope_decoder')]
        iterable $scopeDecoders = [],
    ) {
        $decoders = [];
        foreach ($scopeDecoders as $decoder) {
            $decoders[] = $decoder;
        }
        $this->scopeDecoders = $decoders;
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has(self::SUBJECT_HEADER);
    }

    public function authenticate(Request $request): Passport
    {
        $rawSubject = $request->headers->get(self::SUBJECT_HEADER);
        $subject = null !== $rawSubject ? trim($rawSubject) : '';
        if ('' === $subject) {
            throw new CustomUserMessageAuthenticationException('Missing authentication subject.');
        }

        $permissions = $this->permissionDecoder->decodeHeader(
            $request->headers->get(self::PERMISSIONS_HEADER),
        );

        $decodedScopes = [];
        foreach ($this->scopeDecoders as $decoder) {
            $scope = $decoder->decode($request);
            if (null !== $scope) {
                $decodedScopes[] = $scope;
            }
        }
        $scopes = SecurityScopes::fromList($decodedScopes);

        return new SelfValidatingPassport(
            new UserBadge(
                $subject,
                static fn (string $identifier): SecurityUser => new SecurityUser(
                    identifier: '' !== $identifier ? $identifier : $subject,
                    roles: ['ROLE_USER'],
                    permissions: $permissions,
                    scopes: $scopes,
                ),
            ),
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->entryPoint->start($request, $exception);
    }
}
