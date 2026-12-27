<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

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
    public const string ALLOWED_EMAIL_DOMAIN_HEADER = 'X-Auth-Email-Domain';

    public function __construct(
        private readonly ProblemAuthenticationEntryPoint $entryPoint,
    ) {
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

        $rawDomain = $request->headers->get(self::ALLOWED_EMAIL_DOMAIN_HEADER);
        $allowedEmailDomain = null;
        if (null !== $rawDomain) {
            $trimmedDomain = trim($rawDomain);
            if ('' !== $trimmedDomain) {
                $allowedEmailDomain = $trimmedDomain;
            }
        }

        return new SelfValidatingPassport(
            new UserBadge(
                $subject,
                static fn (string $identifier): SecurityUser => new SecurityUser(
                    identifier: '' !== $identifier ? $identifier : $subject,
                    roles: ['ROLE_USER'],
                    allowedEmailDomain: $allowedEmailDomain,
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
