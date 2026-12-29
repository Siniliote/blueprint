<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PaginatedResult;
use App\Shared\Domain\Pagination\Sort;
use App\Shared\Domain\Pagination\SortDirection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * @template TEntity of object
 */
class FluentQueryBuilder
{
    public const string JOIN_LEFT = 'left';
    public const string JOIN_INNER = 'inner';
    public const string LIKE_ESCAPE_CHAR = '\\';

    private QueryBuilder $qb;
    private ?string $rootAlias = null;

    /** @var array<string, true> */
    private array $joinedAliases = [];

    public function __construct(
        EntityManagerInterface $entityManager,
    ) {
        $this->qb = $entityManager->createQueryBuilder();
    }

    /**
     * @param class-string<TEntity> $entityClass
     */
    public function from(string $entityClass, string $alias): static
    {
        $this->rootAlias = $alias;
        $this->qb->select($alias)->from($entityClass, $alias);

        return $this;
    }

    public function ensureJoin(string $alias, string $join, string $joinType = self::JOIN_LEFT): static
    {
        if (isset($this->joinedAliases[$alias])) {
            return $this;
        }

        match ($joinType) {
            self::JOIN_LEFT => $this->qb->leftJoin($join, $alias),
            self::JOIN_INNER => $this->qb->innerJoin($join, $alias),
            default => throw new \InvalidArgumentException(sprintf('Unsupported join type "%s".', $joinType)),
        };

        $this->joinedAliases[$alias] = true;

        return $this;
    }

    /**
     * @param array<string, mixed>                                            $parameters
     * @param array<string, ParameterType|ArrayParameterType|string|int|null> $parameterTypes
     */
    public function where(string $fragment, array $parameters = [], array $parameterTypes = []): static
    {
        if ('' === trim($fragment)) {
            return $this;
        }

        $this->qb->andWhere($fragment);
        foreach ($parameters as $name => $value) {
            $this->qb->setParameter($name, $value, $parameterTypes[$name] ?? null);
        }

        return $this;
    }

    /**
     * @template TField of \BackedEnum
     *
     * @param ?Sort<TField>         $sort
     * @param array<string, string> $whitelist
     * @param list<string>          $dateFields
     */
    public function applySort(?Sort $sort, array $whitelist, array $dateFields = []): static
    {
        if (null === $sort) {
            return $this;
        }

        $fieldKey = (string) $sort->field->value;
        if (!array_key_exists($fieldKey, $whitelist)) {
            throw new \InvalidArgumentException(sprintf('Sort field "%s" is not allowed.', $fieldKey));
        }

        $expression = $whitelist[$fieldKey];
        $direction = SortDirection::DESC === $sort->direction ? 'DESC' : 'ASC';

        // Doctrine DQL does not support NULLS LAST syntax; order non-null values before null values explicitly.
        $this->qb->addOrderBy(sprintf('CASE WHEN %s IS NULL THEN 1 ELSE 0 END', $expression), 'ASC');

        $sortExpression = in_array($fieldKey, $dateFields, true)
            ? sprintf("DATE_DIFF(%s, '1970-01-01')", $expression)
            : $expression;

        $this->qb->addOrderBy($sortExpression, $direction);

        return $this;
    }

    /**
     * @return PaginatedResult<TEntity>
     */
    public function paginate(Page $page): PaginatedResult
    {
        if (null === $this->rootAlias) {
            throw new \LogicException('from() must be called before paginate().');
        }

        $countQb = clone $this->qb;
        $countQb
            ->select(sprintf('COUNT(DISTINCT %s.id)', $this->rootAlias))
            ->resetDQLPart('orderBy')
            ->setFirstResult(null)
            ->setMaxResults(null);

        $rawTotal = $countQb->getQuery()->getSingleScalarResult();
        $total = is_numeric($rawTotal) ? (int) $rawTotal : 0;

        $itemsQb = clone $this->qb;
        $itemsQb
            ->addOrderBy(sprintf('%s.id', $this->rootAlias), 'ASC')
            ->setFirstResult($page->offset())
            ->setMaxResults($page->limit);

        /** @var list<TEntity> $items */
        $items = $itemsQb->getQuery()->getResult();

        return new PaginatedResult(
            items: $items,
            total: $total,
            page: $page,
        );
    }

    public static function likeContains(string $value): string
    {
        return '%'.self::escapeLike($value).'%';
    }

    public static function likePrefix(string $value): string
    {
        return self::escapeLike($value).'%';
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(
            [self::LIKE_ESCAPE_CHAR, '%', '_'],
            [self::LIKE_ESCAPE_CHAR.self::LIKE_ESCAPE_CHAR, self::LIKE_ESCAPE_CHAR.'%', self::LIKE_ESCAPE_CHAR.'_'],
            $value,
        );
    }
}
