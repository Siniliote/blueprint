<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine\Listing;

use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Listing\InterviewSortField;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessStatus;
use App\Interview\Domain\ValueObject\InterviewStatus;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\Shared\Infrastructure\Persistence\Doctrine\FluentQueryBuilder;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * @extends FluentQueryBuilder<Interview>
 */
#[Exclude]
final class InterviewQueryBuilder extends FluentQueryBuilder
{
    public const string ALIAS = 'i';

    public static function create(EntityManagerInterface $entityManager): self
    {
        return (new self($entityManager))->from(Interview::class, self::ALIAS);
    }

    public function withLeadAccess(bool $isLead): static
    {
        if (!$isLead) {
            return $this->where('1 = 0');
        }

        return $this;
    }

    public function withCollaboratorId(?CollaboratorId $collaboratorId): static
    {
        if (null === $collaboratorId) {
            return $this;
        }

        return $this->where(
            sprintf('IDENTITY(%s.collaborator) = :collaboratorId', self::ALIAS),
            ['collaboratorId' => $collaboratorId->toString()],
        );
    }

    public function withProfile(?CollaboratorProfile $profile): static
    {
        if (null === $profile) {
            return $this;
        }

        return $this->where(
            sprintf('%s.collaboratorProfile = :profile', self::ALIAS),
            ['profile' => $profile->value],
        );
    }

    public function withPeriod(?string $period): static
    {
        if (null === $period) {
            return $this;
        }

        $trimmed = mb_trim($period);
        if ('' === $trimmed) {
            return $this;
        }

        $pattern = self::likeContains(mb_strtolower($trimmed, 'UTF-8'));

        return $this->where(
            sprintf(
                "LOWER(%s.period) LIKE LOWER(:period) ESCAPE '%s'",
                self::ALIAS,
                self::LIKE_ESCAPE_CHAR,
            ),
            ['period' => $pattern],
        );
    }

    public function withStatus(?InterviewStatus $status): static
    {
        if (null === $status) {
            return $this;
        }

        return $this->where(
            sprintf('%s.status = :status', self::ALIAS),
            ['status' => $status->value],
        );
    }

    public function withAccessStatus(?InterviewAccessStatus $accessStatus, \DateTimeImmutable $now): static
    {
        if (null === $accessStatus) {
            return $this;
        }

        $utcNow = $now->setTimezone(new \DateTimeZone('UTC'));

        return match ($accessStatus) {
            InterviewAccessStatus::INACTIVE => $this->where(
                sprintf(
                    'NOT EXISTS (SELECT a.id FROM %s a WHERE a.interview = %s)',
                    InterviewAccess::class,
                    self::ALIAS,
                ),
            ),
            InterviewAccessStatus::REVOKED => $this->where(
                sprintf(
                    'EXISTS (SELECT a.id FROM %s a WHERE a.interview = %s AND a.status = :accessStatusRevoked)',
                    InterviewAccess::class,
                    self::ALIAS,
                ),
                ['accessStatusRevoked' => InterviewAccessStatus::REVOKED->value],
            ),
            InterviewAccessStatus::EXPIRED => $this->where(
                sprintf(
                    'EXISTS (SELECT a.id FROM %s a WHERE a.interview = %s AND a.status != :accessStatusRevoked AND a.expiresAt IS NOT NULL AND a.expiresAt <= :accessStatusNow)',
                    InterviewAccess::class,
                    self::ALIAS,
                ),
                [
                    'accessStatusRevoked' => InterviewAccessStatus::REVOKED->value,
                    'accessStatusNow' => $utcNow,
                ],
                [
                    'accessStatusNow' => Types::DATETIMETZ_IMMUTABLE,
                ],
            ),
            InterviewAccessStatus::ACTIVE => $this->where(
                sprintf(
                    'EXISTS (SELECT a.id FROM %s a WHERE a.interview = %s AND a.status != :accessStatusRevoked AND (a.expiresAt IS NULL OR a.expiresAt > :accessStatusNow))',
                    InterviewAccess::class,
                    self::ALIAS,
                ),
                [
                    'accessStatusRevoked' => InterviewAccessStatus::REVOKED->value,
                    'accessStatusNow' => $utcNow,
                ],
                [
                    'accessStatusNow' => Types::DATETIMETZ_IMMUTABLE,
                ],
            ),
        };
    }

    /**
     * @param ?Sort<InterviewSortField> $sort
     */
    public function sortedBy(?Sort $sort): static
    {
        if (null === $sort) {
            /** @var Sort<InterviewSortField> $effectiveSort */
            $effectiveSort = new Sort(InterviewSortField::CREATED_AT, SortDirection::DESC);
        } else {
            $effectiveSort = $sort;
        }

        $expression = match ($effectiveSort->field) {
            InterviewSortField::CREATED_AT => self::ALIAS.'.createdAt',
            InterviewSortField::UPDATED_AT => self::ALIAS.'.updatedAt',
            InterviewSortField::PERIOD => self::ALIAS.'.period',
            InterviewSortField::STATUS => self::ALIAS.'.status',
            InterviewSortField::LAST_ACCESSED_AT => self::ALIAS.'.lastCollaboratorAccessedAt',
        };

        return $this->applySort($effectiveSort, [$effectiveSort->field->value => $expression]);
    }
}
