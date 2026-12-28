<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Listing;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Listing\QuestionSortField;
use App\QuestionCatalog\Domain\ValueObject\QuestionStatus;
use App\QuestionCatalog\Domain\ValueObject\RoleTarget;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use App\Shared\Infrastructure\Persistence\Doctrine\FluentQueryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * @extends FluentQueryBuilder<Question>
 */
#[Exclude]
final class QuestionQueryBuilder extends FluentQueryBuilder
{
    public const string ALIAS = 'q';
    public const string THEME_ALIAS = 't';

    public static function create(EntityManagerInterface $entityManager): self
    {
        return (new self($entityManager))->from(Question::class, self::ALIAS);
    }

    public function withLeadAccess(bool $isLead): static
    {
        if (!$isLead) {
            return $this->where('1 = 0');
        }

        return $this;
    }

    public function withSearchText(?string $searchText): static
    {
        if (null === $searchText) {
            return $this;
        }

        $trimmed = mb_trim($searchText);
        if ('' === $trimmed) {
            return $this;
        }

        $this->ensureJoin(self::THEME_ALIAS, sprintf('%s.theme', self::ALIAS), self::JOIN_INNER);

        $pattern = self::likeContains(mb_strtolower($trimmed));

        return $this->where(
            sprintf(
                "(LOWER(%1\$s.label) LIKE LOWER(:searchText) ESCAPE '%3\$s' OR LOWER(%2\$s.name) LIKE LOWER(:searchText) ESCAPE '%3\$s')",
                self::ALIAS,
                self::THEME_ALIAS,
                self::LIKE_ESCAPE_CHAR,
            ),
            ['searchText' => $pattern],
        );
    }

    public function withRoleTarget(?RoleTarget $roleTarget): static
    {
        if (null === $roleTarget) {
            return $this;
        }

        return $this->where(
            sprintf('%s.roleTarget = :roleTarget', self::ALIAS),
            ['roleTarget' => $roleTarget->value],
        );
    }

    public function withThemeId(?ThemeId $themeId): static
    {
        if (null === $themeId) {
            return $this;
        }

        return $this->where(
            sprintf('IDENTITY(%s.theme) = :themeId', self::ALIAS),
            ['themeId' => $themeId->toString()],
        );
    }

    public function withStatus(?QuestionStatus $status): static
    {
        if (null === $status) {
            return $this;
        }

        return $this->where(
            sprintf('%s.status = :status', self::ALIAS),
            ['status' => $status->value],
        );
    }

    public function withRequired(?bool $required): static
    {
        if (null === $required) {
            return $this;
        }

        return $this->where(
            sprintf('%s.required = :required', self::ALIAS),
            ['required' => $required],
        );
    }

    /**
     * @param ?Sort<QuestionSortField> $sort
     */
    public function sortedBy(?Sort $sort): static
    {
        if (null === $sort) {
            /** @var Sort<QuestionSortField> $effectiveSort */
            $effectiveSort = new Sort(QuestionSortField::DISPLAY_ORDER, SortDirection::ASC);
        } else {
            $effectiveSort = $sort;
        }

        $expression = match ($effectiveSort->field) {
            QuestionSortField::DISPLAY_ORDER => self::ALIAS.'.displayOrder',
            QuestionSortField::CREATED_AT => self::ALIAS.'.createdAt',
            QuestionSortField::UPDATED_AT => self::ALIAS.'.updatedAt',
            QuestionSortField::LABEL => self::ALIAS.'.label',
            QuestionSortField::ROLE_TARGET => self::ALIAS.'.roleTarget',
            QuestionSortField::STATUS => self::ALIAS.'.status',
        };

        return $this->applySort($effectiveSort, [$effectiveSort->field->value => $expression]);
    }
}
