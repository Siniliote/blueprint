<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Interview\Application\Service\InterviewAccessEventRecorderInterface;
use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Exception\InterviewAccessAuthenticationFailedException;
use App\Interview\Domain\Exception\TooManyUnlockAttemptsException;
use App\Interview\Domain\Repository\InterviewAccessRepository;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\BruteforceProtectorInterface;
use App\Shared\Application\Security\ConstantTimePasswordVerifierInterface;
use App\Shared\Domain\Security\ActorRole;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class UnlockInterviewAccessHandler
{
    public function __construct(
        private InterviewAccessRepository $accessRepository,
        private InterviewRepository $interviewRepository,
        private InterviewAccessSessionRepository $sessionRepository,
        private AccessTokenHasherInterface $accessTokenHasher,
        private ConstantTimePasswordVerifierInterface $constantTimePasswordVerifier,
        private BruteforceProtectorInterface $bruteforceProtector,
        private InterviewAccessEventRecorderInterface $eventRecorder,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(UnlockInterviewAccessCommand $command): void
    {
        $now = $this->clock->now();
        $tokenHash = $this->accessTokenHasher->hash($command->plainAccessToken);
        $scopeKey = $tokenHash->toString();

        $check = $this->bruteforceProtector->check($scopeKey, $command->clientIp);
        if (!$check->allowed) {
            $blockedAccess = $this->accessRepository->findByTokenHash($tokenHash);
            $this->eventRecorder->record(
                type: InterviewAccessEventType::ACCESS_AUTH_BLOCKED,
                interviewId: $blockedAccess?->interviewId(),
                occurredAt: $now,
                actorIdentifier: null,
                actorRole: ActorRole::COLLABORATOR->value,
                metadata: [
                    'clientIp' => $command->clientIp,
                    'retryAfterSeconds' => $check->retryAfterSeconds,
                ],
            );

            throw TooManyUnlockAttemptsException::retryAfter($check->retryAfterSeconds);
        }

        $access = $this->accessRepository->findByTokenHash($tokenHash);
        $isActive = null !== $access && InterviewAccessStatus::ACTIVE === $access->effectiveStatus($now);

        // Always execute constant-time verification to avoid token-existence timing leaks.
        $passwordValid = $this->constantTimePasswordVerifier->verify(
            $access?->passwordHash(),
            $command->plainPassword,
        );

        if (null === $access || !$isActive || !$passwordValid) {
            $failureDecision = $this->bruteforceProtector->recordFailure($scopeKey, $command->clientIp);
            $this->eventRecorder->record(
                type: InterviewAccessEventType::ACCESS_AUTH_FAILED,
                interviewId: $access?->interviewId(),
                occurredAt: $now,
                actorIdentifier: null,
                actorRole: ActorRole::COLLABORATOR->value,
                metadata: [
                    'clientIp' => $command->clientIp,
                ],
            );

            if (!$failureDecision->allowed) {
                $this->eventRecorder->record(
                    type: InterviewAccessEventType::ACCESS_AUTH_BLOCKED,
                    interviewId: $access?->interviewId(),
                    occurredAt: $now,
                    actorIdentifier: null,
                    actorRole: ActorRole::COLLABORATOR->value,
                    metadata: [
                        'clientIp' => $command->clientIp,
                        'retryAfterSeconds' => $failureDecision->retryAfterSeconds,
                    ],
                );

                throw TooManyUnlockAttemptsException::retryAfter($failureDecision->retryAfterSeconds);
            }

            throw InterviewAccessAuthenticationFailedException::invalidCredentials();
        }

        $this->bruteforceProtector->reset($scopeKey, $command->clientIp);

        $interview = $access->interview();
        $sessionId = InterviewAccessSessionId::fromString($command->sessionId);
        $sessionTokenHash = $this->accessTokenHasher->hash($command->plainSessionToken);

        $session = InterviewAccessSession::issue(
            id: $sessionId,
            access: $access,
            interviewId: $interview->id(),
            collaboratorId: $interview->collaboratorId(),
            tokenHash: $sessionTokenHash,
            now: $now,
        );

        $access->recordSuccessfulAccess($now);
        $interview->recordCollaboratorAccess($now);

        $this->accessRepository->save($access);
        $this->interviewRepository->save($interview);
        $this->sessionRepository->save($session);

        $this->eventRecorder->record(
            type: InterviewAccessEventType::ACCESS_AUTH_SUCCEEDED,
            interviewId: $interview->id(),
            occurredAt: $now,
            actorIdentifier: $interview->collaboratorId()->toString(),
            actorRole: ActorRole::COLLABORATOR->value,
            metadata: [
                'sessionId' => $sessionId->toString(),
            ],
        );
    }
}
