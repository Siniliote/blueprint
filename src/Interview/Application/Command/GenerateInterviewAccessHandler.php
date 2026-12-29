<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Interview\Application\Service\InterviewAccessEventRecorderInterface;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Exception\InterviewAccessAlreadyExistsException;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Repository\InterviewAccessRepository;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\Service\AccessPasswordHasherInterface;
use App\Interview\Domain\Service\AccessTokenHasherInterface;
use App\Interview\Domain\ValueObject\AccessPassword;
use App\Interview\Domain\ValueObject\InterviewAccessEventType;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class GenerateInterviewAccessHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewRepository $interviewRepository,
        private InterviewAccessRepository $accessRepository,
        private AccessTokenHasherInterface $tokenHasher,
        private AccessPasswordHasherInterface $passwordHasher,
        private InterviewAccessEventRecorderInterface $eventRecorder,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(GenerateInterviewAccessCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(InterviewPermissionNode::InterviewAccess, Action::Create),
            new InterviewResourceContext(),
        );

        $accessId = InterviewAccessId::fromString($command->accessId);
        $interviewId = InterviewId::fromString($command->interviewId);

        $interview = $this->interviewRepository->findById($interviewId);
        if (null === $interview) {
            throw InterviewNotFoundException::withId($interviewId);
        }

        if (null !== $this->accessRepository->findByInterviewId($interviewId)) {
            throw InterviewAccessAlreadyExistsException::forInterview($interviewId);
        }

        $password = AccessPassword::create($command->plainPassword)->valueOrThrow();
        $tokenHash = $this->tokenHasher->hash($command->plainAccessToken);
        $passwordHash = $this->passwordHasher->hash($password);
        $now = $this->clock->now();

        $access = InterviewAccess::generate(
            id: $accessId,
            interview: $interview,
            tokenHash: $tokenHash,
            passwordHash: $passwordHash,
            expiresAt: $command->expiresAt,
            now: $now,
        );

        $this->accessRepository->save($access);

        $actorRole = $command->actor->scopes->get(ActorRoleScope::class)?->role()->value;
        $this->eventRecorder->record(
            type: InterviewAccessEventType::ACCESS_GENERATED,
            interviewId: $interviewId,
            occurredAt: $now,
            actorIdentifier: $command->actor->identifier,
            actorRole: $actorRole,
            metadata: [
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
