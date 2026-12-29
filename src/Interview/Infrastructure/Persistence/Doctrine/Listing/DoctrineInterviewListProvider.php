<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Listing;

use App\Interview\Domain\Listing\InterviewListProviderInterface;
use App\Interview\Domain\Listing\InterviewSearchCriteria;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class DoctrineInterviewListProvider implements InterviewListProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function search(
        InterviewSearchCriteria $criteria,
        Page $page,
        ?Sort $sort = null,
    ): PaginatedResult {
        return InterviewQueryBuilder::create($this->entityManager)
            // 1. Mandatory & security perimeter filters first
            ->withLeadAccess($criteria->leadAccess)
            // 2. Optional client filters
            ->withCollaboratorId($criteria->collaboratorId)
            ->withProfile($criteria->profile)
            ->withPeriod($criteria->period)
            ->withStatus($criteria->status)
            ->withAccessStatus($criteria->accessStatus, $this->clock->now())
            // 3. Whitelisted sorting & pagination (deterministic fallback createdAt DESC, id ASC)
            ->sortedBy($sort)
            ->paginate($page);
    }
}
