<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Interview\Application\Service\InterviewAccessEventRecorderInterface;
use App\Interview\Domain\Exception\InterviewAccessNotActiveException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Repository\InterviewAccessRepository;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\Service\AccessPasswordHasherInterface;
use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\ValueObject\AccessPassword;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class RegenerateInterviewAccessHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewRepository $interviewRepository,
        private InterviewAccessRepository $accessRepository,
        private InterviewAccessSessionRepository $sessionRepository,
        private AccessTokenHasherInterface $tokenHasher,
        private AccessPasswordHasherInterface $passwordHasher,
        private InterviewAccessEventRecorderInterface $eventRecorder,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(RegenerateInterviewAccessCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(InterviewPermissionNode::InterviewAccess, Action::Update),
            new InterviewResourceContext(),
        );

        $interviewId = InterviewId::fromString($command->interviewId);

        if (null === $this->interviewRepository->findById($interviewId)) {
            throw InterviewNotFoundException::withId($interviewId);
        }

        $access = $this->accessRepository->findByInterviewId($interviewId);
        if (null === $access) {
            throw InterviewAccessNotActiveException::forInterview($interviewId);
        }

        $newPasswordHash = null;
        if (null !== $command->plainPassword) {
            $password = AccessPassword::create($command->plainPassword)->valueOrThrow();
            $newPasswordHash = $this->passwordHasher->hash($password);
        }

        $newTokenHash = $this->tokenHasher->hash($command->plainAccessToken);
        $now = $this->clock->now();

        $access->regenerate(
            newTokenHash: $newTokenHash,
            newPasswordHash: $newPasswordHash,
            expiresAt: $command->expiresAt,
            now: $now,
        );

        $this->accessRepository->save($access);
        $this->sessionRepository->revokeAllActiveByAccessId($access->id(), $now, 'access_regenerated');

        $actorRole = $command->actor->scopes->get(ActorRoleScope::class)?->role()->value;
        $this->eventRecorder->record(
            type: InterviewAccessEventType::ACCESS_REGENERATED,
            interviewId: $interviewId,
            occurredAt: $now,
            actorIdentifier: $command->actor->identifier,
            actorRole: $actorRole,
            metadata: [
                'passwordChanged' => null !== $newPasswordHash,
                'expiresAt' => self::formatUtc($command->expiresAt),
            ],
        );
    }

    private static function formatUtc(?\DateTimeImmutable $dateTime): ?string
    {
        if (null === $dateTime) {
            return null;
        }

        return $dateTime->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM);
    }
}
