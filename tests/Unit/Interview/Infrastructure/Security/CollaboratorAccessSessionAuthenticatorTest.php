<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Infrastructure\Security;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Infrastructure\Security\CollaboratorAccessSessionAuthenticator;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\Permission;
use App\Shared\Infrastructure\Http\ProblemDetailsNormalizer;
use App\Shared\Infrastructure\Security\ProblemAuthenticationEntryPoint;
use App\Shared\Infrastructure\Security\SecurityUser;
use App\Shared\Problem\ProblemInstanceIdGenerator;
use App\Shared\Problem\ProblemTypeCatalog;
use App\Shared\Problem\SharedProblemTypeProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class CollaboratorAccessSessionAuthenticatorTest extends TestCase
{
    public function testSupportsOnlyWhenAuthorizationHeaderIsPresent(): void
    {
        $authenticator = $this->createAuthenticator(null, new MockClock('2026-03-01T10:00:00+00:00'));

        self::assertFalse($authenticator->supports(new Request()));
        self::assertTrue($authenticator->supports(new Request(server: ['HTTP_AUTHORIZATION' => 'Bearer abc'])));
        self::assertTrue($authenticator->supports(new Request(server: ['HTTP_AUTHORIZATION' => ''])));
    }

    #[DataProvider('provideCombinedHeaderCases')]
    public function testRejectsAuthorizationCombinedWithAnyXAuthHeader(string $extraHeaderName, string $extraHeaderValue): void
    {
        $authenticator = $this->createAuthenticator(null, new MockClock('2026-03-01T10:00:00+00:00'));
        $request = new Request();
        $request->headers->set('Authorization', 'Bearer valid-token');
        $request->headers->set($extraHeaderName, $extraHeaderValue);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Authentication headers cannot be combined.');

        $authenticator->authenticate($request);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideCombinedHeaderCases(): iterable
    {
        yield 'X-Auth-Subject' => ['X-Auth-Subject', 'lead@example.com'];
        yield 'X-Auth-Role' => ['X-Auth-Role', 'LEAD'];
        yield 'X-Auth-Permissions' => ['X-Auth-Permissions', 'interview:read'];
    }

    #[DataProvider('provideMalformedAuthorizationHeaders')]
    public function testRejectsMalformedAuthorizationHeaderFailClosed(string $headerValue): void
    {
        $authenticator = $this->createAuthenticator(null, new MockClock('2026-03-01T10:00:00+00:00'));
        $request = new Request();
        $request->headers->set('Authorization', $headerValue);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Invalid authorization header.');

        $authenticator->authenticate($request);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMalformedAuthorizationHeaders(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace only' => ['   '];
        yield 'Basic scheme' => ['Basic dXNlcjpwYXNz'];
        yield 'Bearer without token' => ['Bearer '];
        yield 'Bearer with extra space' => ['Bearer tok extra'];
        yield 'lowercase bearer' => ['bearer valid-token'];
    }

    public function testRejectsMultiValueAuthorizationHeader(): void
    {
        $authenticator = $this->createAuthenticator(null, new MockClock('2026-03-01T10:00:00+00:00'));
        $request = new Request();
        $request->headers->set('Authorization', ['Bearer token1', 'Bearer token2']);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessage('Invalid authorization header.');

        $authenticator->authenticate($request);
    }

    public function testAuthenticatesValidSessionTouchesSlidingTtlAndBuildsScopedSecurityUser(): void
    {
        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $t10 = new \DateTimeImmutable('2026-03-01T10:10:00+00:00');
        [$session] = $this->createSession($t0, 'valid-session-token');

        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('executeStatement')
            ->with(
                'UPDATE interview_access_sessions SET expires_at = :expiresAt, last_seen_at = :lastSeenAt WHERE id = :id',
                [
                    'expiresAt' => '2026-03-01T10:40:00+00:00',
                    'lastSeenAt' => '2026-03-01T10:10:00+00:00',
                    'id' => $session->id()->toString(),
                ],
            );

        $authenticator = $this->createAuthenticator($session, new MockClock($t10), $connection);
        $request = new Request();
        $request->headers->set('Authorization', 'Bearer valid-session-token');

        $passport = $authenticator->authenticate($request);
        self::assertInstanceOf(SelfValidatingPassport::class, $passport);

        // Zero ORM UnitOfWork side-effect: the managed session entity MUST NOT be mutated in memory
        self::assertNull($session->lastSeenAt());
        self::assertSame('2026-03-01T10:30:00+00:00', $session->expiresAt()->format(\DateTimeInterface::ATOM));

        $user = $passport->getUser();
        self::assertInstanceOf(SecurityUser::class, $user);

        $subject = $user->toAuthenticatedSubject();
        self::assertSame('collaborator:'.$session->collaboratorId()->toString(), $subject->identifier);
        self::assertSame(ActorRole::COLLABORATOR, $subject->scopes->get(ActorRoleScope::class)?->role());

        $collabScope = $subject->scopes->get(CollaboratorAccessScope::class);
        self::assertNotNull($collabScope);
        self::assertSame($session->collaboratorId()->toString(), $collabScope->collaboratorId());
        self::assertSame($session->interviewId()->toString(), $collabScope->interviewId());
        self::assertSame($session->id()->toString(), $collabScope->sessionId());

        self::assertTrue($subject->permissions->has(new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Read)));
        self::assertTrue($subject->permissions->has(new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Update)));
        self::assertFalse($subject->permissions->has(new Permission(InterviewPermissionNode::Interview, Action::Read)));

        // onAuthenticationSuccess returns null; onAuthenticationFailure returns 401 RFC 9457
        self::assertNull($authenticator->onAuthenticationSuccess($request, self::createStub(TokenInterface::class), 'main'));
        $failureResponse = $authenticator->onAuthenticationFailure($request, new CustomUserMessageAuthenticationException('nope'));
        self::assertSame(401, $failureResponse->getStatusCode());
        self::assertSame('application/problem+json', $failureResponse->headers->get('Content-Type'));
    }

    public function testRejectsInactiveRevokedExpiredAndStaleCredentialVersionSessions(): void
    {
        $t0 = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $request = new Request();
        $request->headers->set('Authorization', 'Bearer tok');

        // 1. Unknown session
        try {
            $this->createAuthenticator(null, new MockClock($t0))->authenticate($request);
            self::fail('Expected exception for unknown session.');
        } catch (CustomUserMessageAuthenticationException $e) {
            self::assertSame('Invalid or expired session.', $e->getMessage());
        }

        // 2. Revoked session
        [$revokedSession] = $this->createSession($t0, 'tok');
        $revokedSession->revoke($t0, 'logout');
        try {
            $this->createAuthenticator($revokedSession, new MockClock($t0))->authenticate($request);
            self::fail('Expected exception for revoked session.');
        } catch (CustomUserMessageAuthenticationException) {
            // Expected
        }

        // 3. Sliding TTL expired (T+30m)
        [$expiredSession] = $this->createSession($t0, 'tok');
        try {
            $this->createAuthenticator($expiredSession, new MockClock('2026-03-01T10:30:00+00:00'))->authenticate($request);
            self::fail('Expected exception for expired session.');
        } catch (CustomUserMessageAuthenticationException) {
            // Expected
        }

        // 4. Stale credentialVersion (password was reset on parent access)
        [$staleSession, $access] = $this->createSession($t0, 'tok');
        $access->resetPassword('new-hash', $t0);
        try {
            $this->createAuthenticator($staleSession, new MockClock($t0))->authenticate($request);
            self::fail('Expected exception for stale credential version.');
        } catch (CustomUserMessageAuthenticationException) {
            // Expected
        }

        // 5. Revoked parent access
        [$revokedAccessSession, $revokedAccess] = $this->createSession($t0, 'tok');
        $revokedAccess->revoke($t0);
        try {
            $this->createAuthenticator($revokedAccessSession, new MockClock($t0))->authenticate($request);
            self::fail('Expected exception for revoked parent access.');
        } catch (CustomUserMessageAuthenticationException) {
            // Expected
        }
    }

    private function createAuthenticator(
        ?InterviewAccessSession $session,
        MockClock $clock,
        ?Connection $connection = null,
    ): CollaboratorAccessSessionAuthenticator {
        $entryPoint = new ProblemAuthenticationEntryPoint(
            new ProblemInstanceIdGenerator(),
            new ProblemTypeCatalog('https://api.example.test', [new SharedProblemTypeProvider()]),
            new ProblemDetailsNormalizer(),
        );
        $hasher = new class implements AccessTokenHasherInterface {
            public function hash(#[\SensitiveParameter] string $plainToken): AccessTokenHash
            {
                return AccessTokenHash::fromString(hash('sha256', $plainToken));
            }
        };
        $sessionRepo = new class($session) implements InterviewAccessSessionRepository {
            public function __construct(private readonly ?InterviewAccessSession $session)
            {
            }

            public function save(InterviewAccessSession $session): void
            {
            }

            public function findById(InterviewAccessSessionId $id): ?InterviewAccessSession
            {
                return $this->session;
            }

            public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccessSession
            {
                return null !== $this->session && $this->session->tokenHash()->equals($tokenHash) ? $this->session : null;
            }

            public function revokeAllActiveByAccessId(InterviewAccessId $accessId, \DateTimeImmutable $revokedAt, string $reason): void
            {
            }
        };

        return new CollaboratorAccessSessionAuthenticator(
            $entryPoint,
            $hasher,
            $sessionRepo,
            $connection ?? self::createStub(Connection::class),
            $clock,
        );
    }

    /**
     * @return array{InterviewAccessSession, InterviewAccess}
     */
    private function createSession(\DateTimeImmutable $now, string $plainSessionToken): array
    {
        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Auth'),
            CollaboratorProfile::BACK,
            $now,
        );
        $idGenerator = new class implements InterviewIdGenerator {
            public function nextCollaboratorId(): CollaboratorId
            {
                return CollaboratorId::generate();
            }

            public function nextInterviewId(): InterviewId
            {
                return InterviewId::generate();
            }

            public function nextQuestionEntryId(): InterviewQuestionEntryId
            {
                return InterviewQuestionEntryId::generate();
            }

            public function nextAccessId(): InterviewAccessId
            {
                return InterviewAccessId::generate();
            }

            public function nextAccessEventId(): InterviewAccessEventId
            {
                return InterviewAccessEventId::generate();
            }

            public function nextAccessSessionId(): InterviewAccessSessionId
            {
                return InterviewAccessSessionId::generate();
            }
        };
        $interview = Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        $access = InterviewAccess::generate(
            InterviewAccessId::generate(),
            $interview,
            AccessTokenHash::fromString(hash('sha256', 'access-token')),
            'hash',
            null,
            $now,
        );
        $session = InterviewAccessSession::issue(
            InterviewAccessSessionId::generate(),
            $access,
            $interview->id(),
            $collaborator->id(),
            AccessTokenHash::fromString(hash('sha256', $plainSessionToken)),
            $now,
        );

        return [$session, $access];
    }
}
