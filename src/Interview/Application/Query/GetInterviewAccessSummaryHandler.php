<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewAccessSummaryView;
use App\Interview\Domain\Exception\InterviewNotFoundException;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class GetInterviewAccessSummaryHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewRepository $interviewRepository,
        private InterviewAccessSummaryFinderInterface $accessSummaryFinder,
    ) {
    }

    public function __invoke(GetInterviewAccessSummaryQuery $query): InterviewAccessSummaryView
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(InterviewPermissionNode::Interview, Action::Read),
            new InterviewResourceContext(),
        );

        $interviewId = InterviewId::fromString($query->interviewId);
        if (null === $this->interviewRepository->findById($interviewId)) {
            throw InterviewNotFoundException::withId($interviewId);
        }

        return $this->accessSummaryFinder->findByInterviewId($interviewId) ?? new InterviewAccessSummaryView(
            status: InterviewAccessStatus::INACTIVE->value,
            expiresAt: null,
            revokedAt: null,
            lastAccessedAt: null,
        );
    }
}
