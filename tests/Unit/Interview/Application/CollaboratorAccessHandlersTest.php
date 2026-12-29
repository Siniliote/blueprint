<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Application;

use App\Interview\Application\Command\LogoutCollaboratorSessionCommand;
use App\Interview\Application\Command\LogoutCollaboratorSessionHandler;
use App\Interview\Application\Command\UnlockInterviewAccessCommand;
use App\Interview\Application\Command\UnlockInterviewAccessHandler;
use App\Interview\Application\Command\UpdateCollaboratorPreparationAnswerCommand;
use App\Interview\Application\Command\UpdateCollaboratorPreparationAnswerHandler;
use App\Interview\Application\DTO\CollaboratorInterviewQuestionView;
use App\Interview\Application\DTO\CollaboratorInterviewView;
use App\Interview\Application\DTO\UnlockedInterviewSessionView;
use App\Interview\Application\DTO\UnlockedSessionMetadataView;
use App\Interview\Application\Query\CollaboratorInterviewFinderInterface;
use App\Interview\Application\Query\GetCollaboratorInterviewEntryHandler;
use App\Interview\Application\Query\GetCollaboratorInterviewEntryQuery;
use App\Interview\Application\Query\GetCollaboratorInterviewHandler;
use App\Interview\Application\Query\GetCollaboratorInterviewQuery;
use App\Interview\Application\Query\GetUnlockedSessionMetadataHandler;
use App\Interview\Application\Query\GetUnlockedSessionMetadataQuery;
use App\Interview\Application\Service\InterviewAccessEventRecorderInterface;
use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Entity\InterviewQuestionEntry;
use App\Interview\Domain\Exception\InterviewAccessAuthenticationFailedException;
use App\Interview\Domain\Exception\InterviewEntryNotFoundException;
use App\Interview\Domain\Exception\InterviewNotEditableException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Exception\TooManyUnlockAttemptsException;
use App\Interview\Domain\Repository\InterviewAccessRepository;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Repository\InterviewQuestionEntryRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\CollaboratorInterviewPermissionStrategy;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorFeedbackStatus;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\FrozenQuestionData;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Application\Security\BruteforceDecision;
use App\Shared\Application\Security\BruteforceProtectorInterface;
use App\Shared\Application\Security\ConstantTimePasswordVerifierInterface;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\CollaboratorAccessScope;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class CollaboratorAccessHandlersTest extends TestCase
{
    public function testUnlockHandlerCoversBlockedUnknownInactiveBadPasswordThresholdAndSuccess(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        [$interview, $access] = $this->createInterviewWithAccess($now, 'valid-token', 'hashed:CorrectPass1!');

        $accessByHash = [$access->tokenHash()->toString() => $access];
        $accessRepo = new class($accessByHash) implements InterviewAccessRepository {
            /** @param array<string, InterviewAccess> $accessByHash */
            public function __construct(public array &$accessByHash)
            {
            }

            public function save(InterviewAccess $access): void
            {
                $this->accessByHash[$access->tokenHash()->toString()] = $access;
            }

            public function findByInterviewId(InterviewId $interviewId): ?InterviewAccess
            {
                return null;
            }

            public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccess
            {
                return $this->accessByHash[$tokenHash->toString()] ?? null;
            }
        };

        $savedInterviews = [];
        $interviewRepo = new class($savedInterviews) implements InterviewRepository {
            /** @param list<Interview> $savedInterviews */
            public function __construct(public array &$savedInterviews)
            {
            }

            public function save(Interview $interview): void
            {
                $this->savedInterviews[] = $interview;
            }

            public function findById(InterviewId $id): ?Interview
            {
                return null;
            }

            public function existsByCollaboratorAndNormalizedPeriod(CollaboratorId $collaboratorId, string $normalizedPeriod): bool
            {
                return false;
            }
        };

        /** @var list<InterviewAccessSession> $savedSessions */
        $savedSessions = [];
        $sessionRepo = new class($savedSessions) implements InterviewAccessSessionRepository {
            /** @param list<InterviewAccessSession> $savedSessions */
            public function __construct(public array &$savedSessions)
            {
            }

            public function save(InterviewAccessSession $session): void
            {
                $this->savedSessions[] = $session;
            }

            public function findById(InterviewAccessSessionId $id): ?InterviewAccessSession
            {
                return null;
            }

            public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccessSession
            {
                return null;
            }

            public function revokeAllActiveByAccessId(InterviewAccessId $accessId, \DateTimeImmutable $revokedAt, string $reason): void
            {
            }
        };

        $tokenHasher = new class implements AccessTokenHasherInterface {
            public function hash(#[\SensitiveParameter] string $plainToken): AccessTokenHash
            {
                return AccessTokenHash::fromString(hash('sha256', $plainToken));
            }
        };

        $passwordVerifier = new class implements ConstantTimePasswordVerifierInterface {
            public int $verifyCalls = 0;

            public function verify(?string $passwordHash, #[\SensitiveParameter] string $plainPassword): bool
            {
                ++$this->verifyCalls;

                return null !== $passwordHash && $passwordHash === 'hashed:'.$plainPassword;
            }
        };

        $checkDecision = BruteforceDecision::allow();
        $failureDecision = BruteforceDecision::allow();
        $resetCalls = 0;
        $bruteforce = new class($checkDecision, $failureDecision, $resetCalls) implements BruteforceProtectorInterface {
            public function __construct(
                public BruteforceDecision &$checkDecision,
                public BruteforceDecision &$failureDecision,
                public int &$resetCalls,
            ) {
            }

            public function check(string $scopeKey, string $clientIp): BruteforceDecision
            {
                return $this->checkDecision;
            }

            public function recordFailure(string $scopeKey, string $clientIp): BruteforceDecision
            {
                return $this->failureDecision;
            }

            public function reset(string $scopeKey, string $clientIp): void
            {
                ++$this->resetCalls;
            }
        };

        /** @var list<array{type: InterviewAccessEventType, interviewId: ?string, metadata: array<string, scalar|null>}> $events */
        $events = [];
        $eventRecorder = new class($events) implements InterviewAccessEventRecorderInterface {
            /** @param list<array{type: InterviewAccessEventType, interviewId: ?string, metadata: array<string, scalar|null>}> $events */
            public function __construct(public array &$events)
            {
            }

            public function record(
                InterviewAccessEventType $type,
                ?InterviewId $interviewId,
                \DateTimeImmutable $occurredAt,
                ?string $actorIdentifier,
                ?string $actorRole,
                array $metadata = [],
            ): void {
                $this->events[] = [
                    'type' => $type,
                    'interviewId' => $interviewId?->toString(),
                    'metadata' => $metadata,
                ];
            }
        };

        $handler = new UnlockInterviewAccessHandler(
            $accessRepo,
            $interviewRepo,
            $sessionRepo,
            $tokenHasher,
            $passwordVerifier,
            $bruteforce,
            $eventRecorder,
            new MockClock($now),
        );

        // 1. Already blocked -> 429 + ACCESS_AUTH_BLOCKED without verifying password
        $checkDecision = BruteforceDecision::block(120);
        try {
            $handler(new UnlockInterviewAccessCommand('valid-token', 'CorrectPass1!', '127.0.0.1', InterviewAccessSessionId::generate()->toString(), 'sess-1'));
            self::fail('Expected TooManyUnlockAttemptsException.');
        } catch (TooManyUnlockAttemptsException $e) {
            self::assertSame(120, $e->retryAfterSeconds);
            self::assertSame(0, $passwordVerifier->verifyCalls);
            self::assertSame(InterviewAccessEventType::ACCESS_AUTH_BLOCKED, $events[0]['type']);
        }
        $checkDecision = BruteforceDecision::allow();

        // 2. Unknown token -> STILL runs constant-time verify(null, ...) + 401 + ACCESS_AUTH_FAILED
        try {
            $handler(new UnlockInterviewAccessCommand('unknown-token', 'AnyPass1!', '127.0.0.1', InterviewAccessSessionId::generate()->toString(), 'sess-2'));
            self::fail('Expected InterviewAccessAuthenticationFailedException.');
        } catch (InterviewAccessAuthenticationFailedException) {
            self::assertSame(1, $passwordVerifier->verifyCalls);
            self::assertSame(InterviewAccessEventType::ACCESS_AUTH_FAILED, $events[1]['type']);
            self::assertNull($events[1]['interviewId']);
        }

        // 3. Bad password reaching bruteforce threshold -> records FAILED + BLOCKED and throws 429
        $failureDecision = BruteforceDecision::block(300);
        try {
            $handler(new UnlockInterviewAccessCommand('valid-token', 'WrongPass!', '127.0.0.1', InterviewAccessSessionId::generate()->toString(), 'sess-3'));
            self::fail('Expected TooManyUnlockAttemptsException on threshold.');
        } catch (TooManyUnlockAttemptsException $e) {
            self::assertSame(300, $e->retryAfterSeconds);
            self::assertSame(InterviewAccessEventType::ACCESS_AUTH_FAILED, $events[2]['type']);
            self::assertSame(InterviewAccessEventType::ACCESS_AUTH_BLOCKED, $events[3]['type']);
        }
        $failureDecision = BruteforceDecision::allow();

        // 4. Success -> reset(), issues session, updates lastAccessedAt / lastCollaboratorAccessedAt, records SUCCEEDED
        $sessionIdStr = InterviewAccessSessionId::generate()->toString();
        $handler(new UnlockInterviewAccessCommand('valid-token', 'CorrectPass1!', '127.0.0.1', $sessionIdStr, 'plain-session-token'));

        self::assertSame(1, $resetCalls);
        self::assertCount(1, $savedSessions);
        self::assertSame($sessionIdStr, $savedSessions[0]->id()->toString());
        self::assertSame($now->format(\DateTimeInterface::ATOM), $access->lastAccessedAt()?->format(\DateTimeInterface::ATOM));
        self::assertSame($now->format(\DateTimeInterface::ATOM), $interview->lastCollaboratorAccessedAt()?->format(\DateTimeInterface::ATOM));
        self::assertSame(InterviewAccessEventType::ACCESS_AUTH_SUCCEEDED, $events[4]['type']);
        self::assertSame(['sessionId' => $sessionIdStr], $events[4]['metadata']);

        // 5. Revoked access -> still calls constant-time verifier and throws 401
        $access->revoke($now);
        try {
            $handler(new UnlockInterviewAccessCommand('valid-token', 'CorrectPass1!', '127.0.0.1', InterviewAccessSessionId::generate()->toString(), 'sess-revoked'));
            self::fail('Expected InterviewAccessAuthenticationFailedException on revoked access.');
        } catch (InterviewAccessAuthenticationFailedException) {
            self::assertSame(4, $passwordVerifier->verifyCalls);
        }
    }

    public function testPreparationAnswerLogoutAndQueryHandlersEnforceScopeAndState(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        [$interview, $access] = $this->createInterviewWithAccess($now, 'tok', 'hash');
        $entry = $interview->entries()[0];
        $session = InterviewAccessSession::issue(
            InterviewAccessSessionId::generate(),
            $access,
            $interview->id(),
            $interview->collaboratorId(),
            AccessTokenHash::fromString(hash('sha256', 'sess-tok')),
            $now,
        );

        $interviewRepo = new class([$interview->id()->toString() => $interview]) implements InterviewRepository {
            /** @param array<string, Interview> $items */
            public function __construct(private readonly array $items)
            {
            }

            public function save(Interview $interview): void
            {
            }

            public function findById(InterviewId $id): ?Interview
            {
                return $this->items[$id->toString()] ?? null;
            }

            public function existsByCollaboratorAndNormalizedPeriod(CollaboratorId $collaboratorId, string $normalizedPeriod): bool
            {
                return false;
            }
        };

        $savedEntry = null;
        $entryRepo = new class($entry, $interview->id(), $savedEntry) implements InterviewQuestionEntryRepository {
            public function __construct(
                private readonly InterviewQuestionEntry $entry,
                private readonly InterviewId $interviewId,
                public ?InterviewQuestionEntry &$savedEntry,
            ) {
            }

            public function save(InterviewQuestionEntry $entry): void
            {
                $this->savedEntry = $entry;
            }

            public function findByIdAndInterviewId(InterviewQuestionEntryId $entryId, InterviewId $interviewId): ?InterviewQuestionEntry
            {
                if ($this->entry->id()->equals($entryId) && $this->interviewId->equals($interviewId)) {
                    return $this->entry;
                }

                return null;
            }
        };

        $sessionRepo = new class([$session->id()->toString() => $session]) implements InterviewAccessSessionRepository {
            /** @param array<string, InterviewAccessSession> $items */
            public function __construct(public array $items)
            {
            }

            public function save(InterviewAccessSession $session): void
            {
                $this->items[$session->id()->toString()] = $session;
            }

            public function findById(InterviewAccessSessionId $id): ?InterviewAccessSession
            {
                return $this->items[$id->toString()] ?? null;
            }

            public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccessSession
            {
                return null;
            }

            public function revokeAllActiveByAccessId(InterviewAccessId $accessId, \DateTimeImmutable $revokedAt, string $reason): void
            {
            }
        };

        $questionView = new CollaboratorInterviewQuestionView(
            entryId: $entry->id()->toString(),
            themeName: 'Architecture',
            themeDisplayOrder: 1,
            label: 'Explain CQRS',
            required: true,
            displayOrder: 1,
            answer: 'Prepared answer',
            feedbackStatus: CollaboratorFeedbackStatus::NONE,
            sharedFeedback: null,
        );
        $interviewView = new CollaboratorInterviewView(
            interviewId: $interview->id()->toString(),
            collaboratorName: 'Alice',
            collaboratorProfile: CollaboratorProfile::BACK,
            period: 'S1 2026',
            status: InterviewStatus::PREPARATION,
            templateCapturedAt: $now,
            questions: [$questionView],
        );
        $metadataView = new UnlockedSessionMetadataView($session->expiresAt(), $session->absoluteExpiresAt());

        $finder = new class($interviewView, $questionView, $metadataView, $interview->id(), $entry->id(), $session->id()) implements CollaboratorInterviewFinderInterface {
            public function __construct(
                private readonly CollaboratorInterviewView $interviewView,
                private readonly CollaboratorInterviewQuestionView $questionView,
                private readonly UnlockedSessionMetadataView $metadataView,
                private readonly InterviewId $interviewId,
                private readonly InterviewQuestionEntryId $entryId,
                private readonly InterviewAccessSessionId $sessionId,
            ) {
            }

            public function findByInterviewId(InterviewId $interviewId): ?CollaboratorInterviewView
            {
                return $this->interviewId->equals($interviewId) ? $this->interviewView : null;
            }

            public function findEntryByIdAndInterviewId(InterviewQuestionEntryId $entryId, InterviewId $interviewId): ?CollaboratorInterviewQuestionView
            {
                return $this->entryId->equals($entryId) && $this->interviewId->equals($interviewId) ? $this->questionView : null;
            }

            public function findSessionMetadataById(InterviewAccessSessionId $sessionId): ?UnlockedSessionMetadataView
            {
                return $this->sessionId->equals($sessionId) ? $this->metadataView : null;
            }
        };

        $guard = new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new CollaboratorInterviewPermissionStrategy(),
        ]));
        $clock = new MockClock($now);

        $actor = new AuthenticatedSubject(
            identifier: 'collaborator:'.$interview->collaboratorId()->toString(),
            permissions: new PermissionSet(
                new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Read),
                new Permission(InterviewPermissionNode::CollaboratorInterview, Action::Update),
            ),
            scopes: new SecurityScopes(
                ActorRoleScope::fromRole(ActorRole::COLLABORATOR),
                new CollaboratorAccessScope($interview->collaboratorId()->toString(), $interview->id()->toString(), $session->id()->toString()),
            ),
        );
        $actorWithoutScope = new AuthenticatedSubject(
            identifier: 'collab-no-scope',
            permissions: $actor->permissions,
            scopes: new SecurityScopes(ActorRoleScope::fromRole(ActorRole::COLLABORATOR)),
        );

        // UpdateCollaboratorPreparationAnswerHandler: happy path
        $updateAnswer = new UpdateCollaboratorPreparationAnswerHandler($guard, $interviewRepo, $entryRepo, $clock);
        $updateAnswer(new UpdateCollaboratorPreparationAnswerCommand($actor, $entry->id()->toString(), 'Prepared answer'));
        self::assertSame($entry, $savedEntry);
        self::assertSame('Prepared answer', $entry->collaboratorAnswer());

        // Foreign entryId -> 404 InterviewEntryNotFoundException
        try {
            $updateAnswer(new UpdateCollaboratorPreparationAnswerCommand($actor, InterviewQuestionEntryId::generate()->toString(), 'Nope'));
            self::fail('Expected InterviewEntryNotFoundException.');
        } catch (InterviewEntryNotFoundException) {
            // Expected
        }

        // Missing scope -> 403
        try {
            $updateAnswer(new UpdateCollaboratorPreparationAnswerCommand($actorWithoutScope, $entry->id()->toString(), 'Nope'));
            self::fail('Expected AccessDeniedException.');
        } catch (AccessDeniedException) {
            // Expected
        }

        // Non-PREPARATION status -> 409 InterviewNotEditableException
        (new \ReflectionClass(Interview::class))->getProperty('status')->setValue($interview, InterviewStatus::CLOSED);
        try {
            $updateAnswer(new UpdateCollaboratorPreparationAnswerCommand($actor, $entry->id()->toString(), 'Late'));
            self::fail('Expected InterviewNotEditableException.');
        } catch (InterviewNotEditableException) {
            // Expected
        }

        // Query handlers
        $getInterview = new GetCollaboratorInterviewHandler($guard, $finder);
        self::assertSame($interviewView, $getInterview(new GetCollaboratorInterviewQuery($actor)));

        $getEntry = new GetCollaboratorInterviewEntryHandler($guard, $finder);
        self::assertSame($questionView, $getEntry(new GetCollaboratorInterviewEntryQuery($actor, $entry->id()->toString())));

        try {
            $getEntry(new GetCollaboratorInterviewEntryQuery($actor, InterviewQuestionEntryId::generate()->toString()));
            self::fail('Expected InterviewEntryNotFoundException.');
        } catch (InterviewEntryNotFoundException) {
            // Expected
        }

        $getMetadata = new GetUnlockedSessionMetadataHandler($finder);
        self::assertSame($metadataView, $getMetadata(new GetUnlockedSessionMetadataQuery($session->id()->toString())));

        try {
            $getMetadata(new GetUnlockedSessionMetadataQuery(InterviewAccessSessionId::generate()->toString()));
            self::fail('Expected InterviewAccessAuthenticationFailedException.');
        } catch (InterviewAccessAuthenticationFailedException) {
            // Expected
        }

        // Unknown interview in GetCollaboratorInterviewHandler -> 404
        $missingInterviewActor = new AuthenticatedSubject(
            identifier: 'collaborator:missing',
            permissions: $actor->permissions,
            scopes: new SecurityScopes(
                ActorRoleScope::fromRole(ActorRole::COLLABORATOR),
                new CollaboratorAccessScope($interview->collaboratorId()->toString(), InterviewId::generate()->toString(), $session->id()->toString()),
            ),
        );
        try {
            $getInterview(new GetCollaboratorInterviewQuery($missingInterviewActor));
            self::fail('Expected InterviewNotFoundException.');
        } catch (InterviewNotFoundException) {
            // Expected
        }

        // LogoutCollaboratorSessionHandler revokes session with reason 'logout'
        $logout = new LogoutCollaboratorSessionHandler($guard, $sessionRepo, $clock);
        $logout(new LogoutCollaboratorSessionCommand($actor));
        self::assertSame('logout', $session->revocationReason());
        self::assertSame($now->format(\DateTimeInterface::ATOM), $session->revokedAt()?->format(\DateTimeInterface::ATOM));

        // UnlockedInterviewSessionView redacts accessToken in __debugInfo
        $unlockedView = new UnlockedInterviewSessionView('raw-secret-token', 'Bearer', $session->expiresAt(), $session->absoluteExpiresAt());
        self::assertSame('[REDACTED]', $unlockedView->__debugInfo()['accessToken']);
    }

    /**
     * @return array{Interview, InterviewAccess}
     */
    private function createInterviewWithAccess(\DateTimeImmutable $now, string $plainToken, string $passwordHash): array
    {
        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice'),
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
            [
                new FrozenQuestionData(
                    sourceQuestionId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c11',
                    sourceThemeId: '01944c9b-2d4f-7b2a-9e21-8f2a1d3c4c01',
                    themeName: 'Architecture',
                    themeDisplayOrder: 1,
                    questionLabel: 'Explain CQRS',
                    roleTarget: 'BACK',
                    required: true,
                    displayOrder: 1,
                ),
            ],
            $idGenerator,
            $now,
        );

        $access = InterviewAccess::generate(
            InterviewAccessId::generate(),
            $interview,
            AccessTokenHash::fromString(hash('sha256', $plainToken)),
            $passwordHash,
            null,
            $now,
        );

        return [$interview, $access];
    }
}
