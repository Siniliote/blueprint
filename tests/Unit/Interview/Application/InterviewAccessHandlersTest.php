<?php

declare(strict_types=1);

namespace App\Tests\Unit\Interview\Application;

use App\Interview\Application\Command\GenerateInterviewAccessCommand;
use App\Interview\Application\Command\GenerateInterviewAccessHandler;
use App\Interview\Application\Command\RegenerateInterviewAccessCommand;
use App\Interview\Application\Command\RegenerateInterviewAccessHandler;
use App\Interview\Application\Command\ResetInterviewAccessPasswordCommand;
use App\Interview\Application\Command\ResetInterviewAccessPasswordHandler;
use App\Interview\Application\Command\RevokeInterviewAccessCommand;
use App\Interview\Application\Command\RevokeInterviewAccessHandler;
use App\Interview\Application\DTO\GeneratedInterviewAccessView;
use App\Interview\Application\DTO\InterviewAccessEventView;
use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Interview\Application\DTO\ResetAccessPasswordView;
use App\Interview\Application\Query\GetInterviewAccessSummaryHandler;
use App\Interview\Application\Query\GetInterviewAccessSummaryQuery;
use App\Interview\Application\Query\InterviewAccessEventFinderInterface;
use App\Interview\Application\Query\InterviewAccessSummaryFinderInterface;
use App\Interview\Application\Query\ListInterviewAccessEventsHandler;
use App\Interview\Application\Query\ListInterviewAccessEventsQuery;
use App\Interview\Application\Service\InterviewAccessEventRecorderInterface;
use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Exception\InterviewAccessAlreadyExistsException;
use App\Interview\Domain\Exception\InterviewAccessNotActiveException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Repository\InterviewAccessRepository;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewLeadPermissionStrategy;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Service\AccessPasswordHasherInterface;
use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessPassword;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessEventId;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRole;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\AuthenticatedSubject;
use App\Shared\Domain\Security\Exception\AccessDeniedException;
use App\Shared\Domain\Security\Permission;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionSet;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Domain\Security\SecurityScopes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class InterviewAccessHandlersTest extends TestCase
{
    public function testGenerateRegenerateResetAndRevokeHandlersLifecycleAndAuditEvents(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $expiresAt = new \DateTimeImmutable('2026-03-10T10:00:00+00:00');
        $interview = $this->createInterview($now);
        $interviewIdStr = $interview->id()->toString();

        $interviewRepo = $this->createInterviewRepo([$interviewIdStr => $interview]);
        /** @var array<string, InterviewAccess> $storedAccesses */
        $storedAccesses = [];
        $accessRepo = $this->createAccessRepo($storedAccesses);

        $tokenHasher = new class implements AccessTokenHasherInterface {
            public function hash(string $plainToken): AccessTokenHash
            {
                return AccessTokenHash::fromString(hash('sha256', $plainToken));
            }
        };
        $passwordHasher = new class implements AccessPasswordHasherInterface {
            public function hash(AccessPassword $password): string
            {
                return 'hashed:'.$password->plainValue();
            }
        };

        /** @var list<array{type: InterviewAccessEventType, interviewId: ?string, actor: ?string, role: ?string, metadata: array<string, scalar|null>}> $recordedEvents */
        $recordedEvents = [];
        $eventRecorder = new class($recordedEvents) implements InterviewAccessEventRecorderInterface {
            /** @param list<array{type: InterviewAccessEventType, interviewId: ?string, actor: ?string, role: ?string, metadata: array<string, scalar|null>}> $recordedEvents */
            public function __construct(private array &$recordedEvents)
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
                $this->recordedEvents[] = [
                    'type' => $type,
                    'interviewId' => $interviewId?->toString(),
                    'actor' => $actorIdentifier,
                    'role' => $actorRole,
                    'metadata' => $metadata,
                ];
            }
        };

        $clock = new MockClock($now);
        $guard = $this->createGuard();
        $lead = $this->makeLeadSubject(
            new Permission(InterviewPermissionNode::InterviewAccess, Action::Create),
            new Permission(InterviewPermissionNode::InterviewAccess, Action::Update),
        );

        /** @var list<array{accessId: string, reason: string}> $revokedSessions */
        $revokedSessions = [];
        $sessionRepo = new class($revokedSessions) implements InterviewAccessSessionRepository {
            /** @param list<array{accessId: string, reason: string}> $revokedSessions */
            public function __construct(private array &$revokedSessions)
            {
            }

            public function save(InterviewAccessSession $session): void
            {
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
                $this->revokedSessions[] = ['accessId' => $accessId->toString(), 'reason' => $reason];
            }
        };

        $generate = new GenerateInterviewAccessHandler($guard, $interviewRepo, $accessRepo, $tokenHasher, $passwordHasher, $eventRecorder, $clock);
        $reset = new ResetInterviewAccessPasswordHandler($guard, $interviewRepo, $accessRepo, $sessionRepo, $passwordHasher, $eventRecorder, $clock);
        $revoke = new RevokeInterviewAccessHandler($guard, $interviewRepo, $accessRepo, $sessionRepo, $eventRecorder, $clock);
        $regenerate = new RegenerateInterviewAccessHandler($guard, $interviewRepo, $accessRepo, $sessionRepo, $tokenHasher, $passwordHasher, $eventRecorder, $clock);

        // 1. Operations before access exists throw InterviewAccessNotActiveException
        try {
            $reset(new ResetInterviewAccessPasswordCommand($lead, $interviewIdStr, 'NewPass123!'));
            self::fail('Expected InterviewAccessNotActiveException.');
        } catch (InterviewAccessNotActiveException) {
            // Expected
        }

        try {
            $revoke(new RevokeInterviewAccessCommand($lead, $interviewIdStr));
            self::fail('Expected InterviewAccessNotActiveException.');
        } catch (InterviewAccessNotActiveException) {
            // Expected
        }

        try {
            $regenerate(new RegenerateInterviewAccessCommand($lead, $interviewIdStr, 'token-regen'));
            self::fail('Expected InterviewAccessNotActiveException.');
        } catch (InterviewAccessNotActiveException) {
            // Expected
        }

        // 2. Generate access
        $generate(new GenerateInterviewAccessCommand(
            actor: $lead,
            accessId: InterviewAccessId::generate()->toString(),
            interviewId: $interviewIdStr,
            plainAccessToken: 'plain-token-1',
            plainPassword: 'Password1!',
            expiresAt: $expiresAt,
        ));
        self::assertArrayHasKey($interviewIdStr, $storedAccesses);
        self::assertSame('hashed:Password1!', $storedAccesses[$interviewIdStr]->passwordHash());
        self::assertSame(InterviewAccessEventType::ACCESS_GENERATED, $recordedEvents[0]['type']);
        self::assertSame(['expiresAt' => '2026-03-10T10:00:00+00:00'], $recordedEvents[0]['metadata']);

        // Second generate fails with 409 domain exception
        try {
            $generate(new GenerateInterviewAccessCommand($lead, InterviewAccessId::generate()->toString(), $interviewIdStr, 'plain-token-dup', 'Password1!'));
            self::fail('Expected InterviewAccessAlreadyExistsException.');
        } catch (InterviewAccessAlreadyExistsException) {
            // Expected
        }

        // 3. Reset password
        $reset(new ResetInterviewAccessPasswordCommand($lead, $interviewIdStr, 'Password2!'));
        self::assertSame('hashed:Password2!', $storedAccesses[$interviewIdStr]->passwordHash());
        self::assertSame(2, $storedAccesses[$interviewIdStr]->credentialVersion());
        self::assertSame(InterviewAccessEventType::PASSWORD_RESET, $recordedEvents[1]['type']);
        self::assertSame(['credentialVersion' => 2], $recordedEvents[1]['metadata']);

        // 4. Revoke
        $revoke(new RevokeInterviewAccessCommand($lead, $interviewIdStr));
        self::assertSame(InterviewAccessStatus::REVOKED, $storedAccesses[$interviewIdStr]->status());
        self::assertSame(InterviewAccessEventType::ACCESS_REVOKED, $recordedEvents[2]['type']);
        self::assertSame(['credentialVersion' => 3], $recordedEvents[2]['metadata']);

        // 5. Regenerate from REVOKED preserving password
        $regenerate(new RegenerateInterviewAccessCommand($lead, $interviewIdStr, 'plain-token-2', null, null));
        self::assertSame('hashed:Password2!', $storedAccesses[$interviewIdStr]->passwordHash());
        self::assertSame(InterviewAccessStatus::ACTIVE, $storedAccesses[$interviewIdStr]->status());
        self::assertSame(InterviewAccessEventType::ACCESS_REGENERATED, $recordedEvents[3]['type']);
        self::assertSame(['passwordChanged' => false, 'expiresAt' => null], $recordedEvents[3]['metadata']);

        // 6. Regenerate replacing password
        $regenerate(new RegenerateInterviewAccessCommand($lead, $interviewIdStr, 'plain-token-3', 'Password3!', $expiresAt));
        self::assertSame('hashed:Password3!', $storedAccesses[$interviewIdStr]->passwordHash());
        self::assertSame(InterviewAccessEventType::ACCESS_REGENERATED, $recordedEvents[4]['type']);
        self::assertSame(['passwordChanged' => true, 'expiresAt' => '2026-03-10T10:00:00+00:00'], $recordedEvents[4]['metadata']);

        // Immediate session revocations were triggered on reset-password, revoke, and both regenerations
        self::assertSame(
            ['password_reset', 'access_revoked', 'access_regenerated', 'access_regenerated'],
            array_column($revokedSessions, 'reason'),
        );

        // 7. Unknown interview throws InterviewNotFoundException
        try {
            $generate(new GenerateInterviewAccessCommand($lead, InterviewAccessId::generate()->toString(), InterviewId::generate()->toString(), 't', 'Password1!'));
            self::fail('Expected InterviewNotFoundException.');
        } catch (InterviewNotFoundException) {
            // Expected
        }

        // 8. Unauthorized actor throws AccessDeniedException
        $this->expectException(AccessDeniedException::class);
        $revoke(new RevokeInterviewAccessCommand(
            new AuthenticatedSubject(
                identifier: 'cto@example.com',
                permissions: new PermissionSet(new Permission(InterviewPermissionNode::InterviewAccess, Action::Update)),
                scopes: new SecurityScopes(new ActorRoleScope(ActorRole::CTO)),
            ),
            $interviewIdStr,
        ));
    }

    public function testSummaryAndEventsQueryHandlersReturnViewsFallbackInactiveOrThrowNotFound(): void
    {
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');
        $interview = $this->createInterview($now);
        $interviewIdStr = $interview->id()->toString();
        $interviewRepo = $this->createInterviewRepo([$interviewIdStr => $interview]);

        $summaryToReturn = null;
        $summaryFinder = new class($summaryToReturn) implements InterviewAccessSummaryFinderInterface {
            public function __construct(private ?InterviewAccessSummaryView &$summaryToReturn)
            {
            }

            public function findByInterviewId(InterviewId $interviewId): ?InterviewAccessSummaryView
            {
                return $this->summaryToReturn;
            }
        };

        $eventView = new InterviewAccessEventView(
            id: InterviewAccessEventId::generate()->toString(),
            interviewId: $interviewIdStr,
            eventType: InterviewAccessEventType::ACCESS_GENERATED,
            occurredAt: $now,
            actorIdentifier: 'lead@example.com',
            actorRole: 'LEAD',
            metadata: ['expiresAt' => null],
        );
        $eventFinder = new class([$eventView]) implements InterviewAccessEventFinderInterface {
            /** @param list<InterviewAccessEventView> $events */
            public function __construct(private readonly array $events)
            {
            }

            public function findByInterviewId(InterviewId $interviewId): array
            {
                return $this->events;
            }
        };

        $guard = $this->createGuard();
        $lead = $this->makeLeadSubject(
            new Permission(InterviewPermissionNode::Interview, Action::Read),
            new Permission(InterviewPermissionNode::InterviewAccess, Action::Read),
        );

        $summaryHandler = new GetInterviewAccessSummaryHandler($guard, $interviewRepo, $summaryFinder);
        $eventsHandler = new ListInterviewAccessEventsHandler($guard, $interviewRepo, $eventFinder);

        // Fallback to INACTIVE when finder returns null
        $fallback = $summaryHandler(new GetInterviewAccessSummaryQuery($lead, $interviewIdStr));
        self::assertSame('INACTIVE', $fallback->status);
        self::assertNull($fallback->expiresAt);

        // Returns actual summary when present
        $summaryToReturn = new InterviewAccessSummaryView('ACTIVE', '2026-03-10T10:00:00+00:00', null, null);
        self::assertSame($summaryToReturn, $summaryHandler(new GetInterviewAccessSummaryQuery($lead, $interviewIdStr)));

        // Events list
        self::assertSame([$eventView], $eventsHandler(new ListInterviewAccessEventsQuery($lead, $interviewIdStr)));

        // Missing interview -> 404
        try {
            $summaryHandler(new GetInterviewAccessSummaryQuery($lead, InterviewId::generate()->toString()));
            self::fail('Expected InterviewNotFoundException.');
        } catch (InterviewNotFoundException) {
            // Expected
        }

        try {
            $eventsHandler(new ListInterviewAccessEventsQuery($lead, InterviewId::generate()->toString()));
            self::fail('Expected InterviewNotFoundException.');
        } catch (InterviewNotFoundException) {
            // Expected
        }

        // Unauthorized -> AccessDeniedException
        $this->expectException(AccessDeniedException::class);
        $eventsHandler(new ListInterviewAccessEventsQuery(
            new AuthenticatedSubject(
                identifier: 'collab@example.com',
                permissions: new PermissionSet(new Permission(InterviewPermissionNode::InterviewAccess, Action::Read)),
                scopes: new SecurityScopes(new ActorRoleScope(ActorRole::COLLABORATOR)),
            ),
            $interviewIdStr,
        ));
    }

    public function testAccessResponseViewsRedactSecretsInDebugInfo(): void
    {
        $expiresAt = new \DateTimeImmutable('2026-03-10T10:00:00+00:00');

        $generatedWithPassword = new GeneratedInterviewAccessView(
            accessUrl: 'https://localhost/interview-access/raw-secret-token',
            qrCodeSvg: '<svg>raw-secret-token</svg>',
            qrCodeDataUri: 'data:image/svg+xml;base64,cmF3LXNlY3JldC10b2tlbg==',
            generatedPassword: 'PlainTempPassword1!',
            status: InterviewAccessStatus::ACTIVE,
            expiresAt: $expiresAt,
        );
        self::assertSame(
            [
                'accessUrl' => '[REDACTED]',
                'qrCodeSvg' => '[REDACTED]',
                'qrCodeDataUri' => '[REDACTED]',
                'generatedPassword' => '[REDACTED]',
                'status' => InterviewAccessStatus::ACTIVE,
                'expiresAt' => $expiresAt,
            ],
            $generatedWithPassword->__debugInfo(),
        );
        $dumpedGenerated = json_encode($generatedWithPassword->__debugInfo(), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('raw-secret-token', $dumpedGenerated);
        self::assertStringNotContainsString('PlainTempPassword1!', $dumpedGenerated);

        $generatedWithoutPassword = new GeneratedInterviewAccessView(
            accessUrl: 'https://localhost/interview-access/raw-secret-token',
            qrCodeSvg: '<svg/>',
            qrCodeDataUri: 'data:image/svg+xml;base64,PHN2Zy8+',
            generatedPassword: null,
            status: InterviewAccessStatus::ACTIVE,
            expiresAt: null,
        );
        self::assertNull($generatedWithoutPassword->__debugInfo()['generatedPassword']);

        $resetWithPassword = new ResetAccessPasswordView(InterviewAccessStatus::ACTIVE, 'ResetTempPass1!', $expiresAt);
        self::assertSame(
            [
                'status' => InterviewAccessStatus::ACTIVE,
                'generatedPassword' => '[REDACTED]',
                'expiresAt' => $expiresAt,
            ],
            $resetWithPassword->__debugInfo(),
        );
        self::assertStringNotContainsString('ResetTempPass1!', json_encode($resetWithPassword->__debugInfo(), \JSON_THROW_ON_ERROR));

        $resetWithoutPassword = new ResetAccessPasswordView(InterviewAccessStatus::ACTIVE, null, null);
        self::assertNull($resetWithoutPassword->__debugInfo()['generatedPassword']);
    }

    /**
     * @param array<string, Interview> $items
     */
    private function createInterviewRepo(array $items): InterviewRepository
    {
        return new class($items) implements InterviewRepository {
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
    }

    /**
     * @param array<string, InterviewAccess> $stored
     */
    private function createAccessRepo(array &$stored): InterviewAccessRepository
    {
        return new class($stored) implements InterviewAccessRepository {
            /** @param array<string, InterviewAccess> $stored */
            public function __construct(private array &$stored)
            {
            }

            public function save(InterviewAccess $access): void
            {
                $this->stored[$access->interviewId()->toString()] = $access;
            }

            public function findByInterviewId(InterviewId $interviewId): ?InterviewAccess
            {
                return $this->stored[$interviewId->toString()] ?? null;
            }

            public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccess
            {
                foreach ($this->stored as $access) {
                    if ($access->tokenHash()->equals($tokenHash)) {
                        return $access;
                    }
                }

                return null;
            }
        };
    }

    private function createInterview(\DateTimeImmutable $now): Interview
    {
        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Back'),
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

        return Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
    }

    private function createGuard(): AuthorizationGuard
    {
        return new AuthorizationGuard(new PermissionDecisionMaker([
            new RbacPermissionStrategy(),
            new InterviewLeadPermissionStrategy(),
        ]));
    }

    private function makeLeadSubject(Permission ...$permissions): AuthenticatedSubject
    {
        return new AuthenticatedSubject(
            identifier: 'lead@example.com',
            permissions: new PermissionSet(...$permissions),
            scopes: new SecurityScopes(new ActorRoleScope(ActorRole::LEAD)),
        );
    }
}
