<?php

declare(strict_types=1);

namespace App\Interview\Application\Query;

use App\Interview\Application\DTO\InterviewListItemResponse;
use App\Interview\Application\Listing\InterviewListMetadataDataLoaderInterface;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Listing\InterviewListProviderInterface;
use App\Interview\Domain\Listing\InterviewSearchCriteria;
use App\Interview\Domain\Listing\InterviewSortField;
use App\Interview\Domain\Security\InterviewPermissionNode;
use App\Interview\Domain\Security\InterviewResourceContext;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Application\Pagination\PaginatedResponse;
use App\Shared\Application\Security\AuthorizationGuard;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Security\Action;
use App\Shared\Domain\Security\ActorRoleScope;
use App\Shared\Domain\Security\Permission;

#[AsQueryHandler]
final readonly class SearchInterviewsQueryHandler
{
    public function __construct(
        private AuthorizationGuard $authorizationGuard,
        private InterviewListProviderInterface $interviewListProvider,
        private InterviewListMetadataDataLoaderInterface $metadataDataLoader,
    ) {
    }

    /**
     * @return PaginatedResponse<InterviewListItemResponse>
     */
    public function __invoke(SearchInterviewsQuery $query): PaginatedResponse
    {
        $this->authorizationGuard->assertGrantedOn(
            $query->actor,
            new Permission(InterviewPermissionNode::Interview, Action::Read),
            new InterviewResourceContext(),
        );

        $actorRoleScope = $query->actor->scopes->get(ActorRoleScope::class);

        $criteria = new InterviewSearchCriteria(
            collaboratorId: null !== $query->collaboratorId ? CollaboratorId::fromString($query->collaboratorId) : null,
            profile: self::parseProfile($query->profile),
            period: self::normalizePeriod($query->period),
            status: self::parseStatus($query->status),
            accessStatus: self::parseAccessStatus($query->accessStatus),
            leadAccess: $actorRoleScope?->isLead() ?? false,
        );
        $page = new Page($query->page, $query->limit);
        $sort = Sort::fromScalars(InterviewSortField::class, $query->sorting, $query->orderBy);

        $result = $this->interviewListProvider->search($criteria, $page, $sort);

        $interviewIds = array_map(
            static fn (Interview $interview): string => $interview->id()->toString(),
            $result->items,
        );
        $this->metadataDataLoader->preload($interviewIds);

        return PaginatedResponse::from(
            $result,
            fn (Interview $interview): InterviewListItemResponse => InterviewListItemResponse::fromEntity(
                $interview,
                $this->metadataDataLoader->resolve($interview->id()->toString()),
            ),
        );
    }

    private static function normalizePeriod(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $trimmed = mb_trim($value);

        return '' === $trimmed ? null : $trimmed;
    }

    private static function parseProfile(?string $value): ?CollaboratorProfile
    {
        if (null === $value) {
            return null;
        }

        return CollaboratorProfile::fromString($value);
    }

    private static function parseStatus(?string $value): ?InterviewStatus
    {
        if (null === $value) {
            return null;
        }

        $resolved = InterviewStatus::tryFrom($value);
        if (null === $resolved) {
            throw new \InvalidArgumentException(sprintf('Invalid interview status "%s".', $value));
        }

        return $resolved;
    }

    private static function parseAccessStatus(?string $value): ?InterviewAccessStatus
    {
        if (null === $value) {
            return null;
        }

        $resolved = InterviewAccessStatus::tryFrom($value);
        if (null === $resolved) {
            throw new \InvalidArgumentException(sprintf('Invalid interview access status "%s".', $value));
        }

        return $resolved;
    }
}
