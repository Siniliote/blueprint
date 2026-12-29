<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewAccessEventView;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class ListInterviewAccessEventsHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewRepository $interviewRepository,
        private InterviewAccessEventFinderInterface $eventFinder,
    ) {
    }

    /**
     * @return list<InterviewAccessEventView>
     */
    public function __invoke(ListInterviewAccessEventsQuery $query): array
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(InterviewPermissionNode::InterviewAccess, Action::Read),
            new InterviewResourceContext(),
        );

        $interviewId = InterviewId::fromString($query->interviewId);
        if (null === $this->interviewRepository->findById($interviewId)) {
            throw InterviewNotFoundException::withId($interviewId);
        }

        return $this->eventFinder->findByInterviewId($interviewId);
    }
}
