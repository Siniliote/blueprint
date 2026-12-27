<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Persistence\Doctrine\Listing;

use App\Shared\Domain\Pagination\Sort;
use App\Shared\Infrastructure\Persistence\Doctrine\FluentQueryBuilder;
use App\User\Domain\Entity\User;
use App\User\Domain\Listing\UserSortField;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * @extends FluentQueryBuilder<User>
 */
#[Exclude]
final class UserQueryBuilder extends FluentQueryBuilder
{
    public const string ALIAS = 'u';

    public static function create(EntityManagerInterface $entityManager): self
    {
        return (new self($entityManager))->from(User::class, self::ALIAS);
    }

    public function withAllowedEmailDomain(?string $allowedEmailDomain): static
    {
        if (null === $allowedEmailDomain) {
            return $this;
        }

        $normalized = ltrim(strtolower(trim($allowedEmailDomain)), '@');
        if ('' === $normalized) {
            return $this;
        }

        $escaped = str_replace(
            [self::LIKE_ESCAPE_CHAR, '%', '_'],
            [self::LIKE_ESCAPE_CHAR.self::LIKE_ESCAPE_CHAR, self::LIKE_ESCAPE_CHAR.'%', self::LIKE_ESCAPE_CHAR.'_'],
            $normalized,
        );

        return $this->where(
            sprintf("LOWER(%s.email) LIKE :allowedEmailDomain ESCAPE '%s'", self::ALIAS, self::LIKE_ESCAPE_CHAR),
            ['allowedEmailDomain' => '%@'.$escaped],
        );
    }

    public function withSearchText(?string $searchText): static
    {
        if (null === $searchText) {
            return $this;
        }

        $trimmed = trim($searchText);
        if ('' === $trimmed) {
            return $this;
        }

        $pattern = self::likeContains(mb_strtolower($trimmed));

        return $this->where(
            sprintf(
                "(LOWER(%1\$s.email) LIKE :searchText ESCAPE '%2\$s' OR LOWER(%1\$s.firstName) LIKE :searchText ESCAPE '%2\$s' OR LOWER(%1\$s.lastName) LIKE :searchText ESCAPE '%2\$s')",
                self::ALIAS,
                self::LIKE_ESCAPE_CHAR,
            ),
            ['searchText' => $pattern],
        );
    }

    public function createdFrom(?\DateTimeImmutable $createdFrom): static
    {
        if (null === $createdFrom) {
            return $this;
        }

        return $this->where(
            sprintf('%s.createdAt >= :createdFrom', self::ALIAS),
            ['createdFrom' => $createdFrom],
        );
    }

    public function createdTo(?\DateTimeImmutable $createdTo): static
    {
        if (null === $createdTo) {
            return $this;
        }

        return $this->where(
            sprintf('%s.createdAt <= :createdTo', self::ALIAS),
            ['createdTo' => $createdTo],
        );
    }

    /**
     * @param ?Sort<UserSortField> $sort
     */
    public function sortedBy(?Sort $sort): static
    {
        if (null === $sort) {
            return $this;
        }

        $expression = match ($sort->field) {
            UserSortField::EMAIL => self::ALIAS.'.email',
            UserSortField::FIRST_NAME => self::ALIAS.'.firstName',
            UserSortField::LAST_NAME => self::ALIAS.'.lastName',
            UserSortField::CREATED_AT => self::ALIAS.'.createdAt',
            UserSortField::UPDATED_AT => self::ALIAS.'.updatedAt',
        };

        return $this->applySort($sort, [$sort->field->value => $expression]);
    }
}
