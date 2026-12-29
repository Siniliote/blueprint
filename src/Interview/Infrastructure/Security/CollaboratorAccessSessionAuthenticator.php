<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Security;

use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\SecurityScopes;
use App\Shared\Infrastructure\Security\ProblemAuthenticationEntryPoint;
use App\Shared\Infrastructure\Security\SecurityUser;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class CollaboratorAccessSessionAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly ProblemAuthenticationEntryPoint $entryPoint,
        private readonly AccessTokenHasherInterface $accessTokenHasher,
        private readonly InterviewAccessSessionRepository $sessionRepository,
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has('Authorization');
    }

    public function authenticate(Request $request): Passport
    {
        foreach ($request->headers->keys() as $headerName) {
            if (str_starts_with(strtolower($headerName), 'x-auth-')) {
                throw new CustomUserMessageAuthenticationException('Authentication headers cannot be combined.');
            }
        }

        $authorizationHeaders = $request->headers->all('Authorization');
        if (1 !== \count($authorizationHeaders) || !\is_string($authorizationHeaders[0])) {
            throw new CustomUserMessageAuthenticationException('Invalid authorization header.');
        }

        if (1 !== preg_match('/\ABearer ([^\s]+)\z/', $authorizationHeaders[0], $matches)) {
            throw new CustomUserMessageAuthenticationException('Invalid authorization header.');
        }

        $tokenHash = $this->accessTokenHasher->hash($matches[1]);
        $session = $this->sessionRepository->findByTokenHash($tokenHash);

        if (null === $session) {
            throw new CustomUserMessageAuthenticationException('Invalid or expired session.');
        }

        $utc = new \DateTimeZone('UTC');
        $now = $this->clock->now()->setTimezone($utc);
        $access = $session->interviewAccess();

        if (
            InterviewAccessStatus::ACTIVE !== $access->effectiveStatus($now)
            || !$session->isActive($now, $access->credentialVersion())
        ) {
            throw new CustomUserMessageAuthenticationException('Invalid or expired session.');
        }

        $slidingExpiry = $now->modify(sprintf('+%d seconds', InterviewAccessSession::SLIDING_TTL_SECONDS));
        $absoluteExpiresAt = $session->absoluteExpiresAt();
        $newExpiresAt = $slidingExpiry < $absoluteExpiresAt ? $slidingExpiry : $absoluteExpiresAt;

        // Update sliding session TTL directly via DBAL without mutating the managed ORM entity in the UnitOfWork.
        $this->connection->executeStatement(
            'UPDATE interview_access_sessions SET expires_at = :expiresAt, last_seen_at = :lastSeenAt WHERE id = :id',
            [
                'expiresAt' => $newExpiresAt->setTimezone($utc)->format(\DateTimeInterface::ATOM),
                'lastSeenAt' => $now->format(\DateTimeInterface::ATOM),
                'id' => $session->id()->toString(),
            ],
        );

        $collaboratorId = $session->collaboratorId()->toString();
        $interviewId = $session->interviewId()->toString();
        $sessionId = $session->id()->toString();
        $identifier = 'collaborator:'.$collaboratorId;

        $permissions = PermissionSet::fromList([
            new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Read),
            new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Update),
        ]);
        $scopes = SecurityScopes::fromList([
            ActorRoleScope::fromRole(ActorRole::COLLABORATOR),
            new CollaboratorAccessScope($collaboratorId, $interviewId, $sessionId),
        ]);

        return new SelfValidatingPassport(
            new UserBadge(
                $identifier,
                static fn (): SecurityUser => new SecurityUser(
                    identifier: $identifier,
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
