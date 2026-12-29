<?php

declare(strict_types=1);

namespace App\Interview\Application\Command;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Exception\CollaboratorNameAlreadyExistsException;
use App\Interview\Domain\Repository\CollaboratorRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;
use Psr\Clock\ClockInterface;

#[AsCommandHandler]
final readonly class CreateCollaboratorHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private CollaboratorRepository $collaboratorRepository,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(CreateCollaboratorCommand $command): void
    {
        $this->authorizationGuard->assertGrantedOn(
            $command->actor,
            new Permission(InterviewPermissionNode::Collaborator, Action::Create),
            new InterviewResourceContext(),
        );

        $collaboratorId = CollaboratorId::fromString($command->id);
        $displayName = CollaboratorName::create($command->displayName)->valueOrThrow();
        $profile = CollaboratorProfile::create($command->profile)->valueOrThrow();

        if ($this->collaboratorRepository->existsByNormalizedName($displayName->normalized())) {
            throw CollaboratorNameAlreadyExistsException::withName($displayName);
        }

        $collaborator = Collaborator::create(
            id: $collaboratorId,
            displayName: $displayName,
            profile: $profile,
            now: $this->clock->now(),
        );

        $this->collaboratorRepository->save($collaborator);
    }
}
