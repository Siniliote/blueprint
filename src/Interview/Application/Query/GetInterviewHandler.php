<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewLeadView;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class GetInterviewHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewLeadFinderInterface $interviewFinder,
    ) {
    }

    public function __invoke(GetInterviewQuery $query): InterviewLeadView
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(InterviewPermissionNode::Interview, Action::Read),
            new InterviewResourceContext(),
        );

        $interviewId = InterviewId::fromString($query->id);
        $interview = $this->interviewFinder->findById($interviewId);

        if (null === $interview) {
            throw InterviewNotFoundException::withId($interviewId);
        }

        return $interview;
    }
}
