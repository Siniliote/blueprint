<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine;

use App\QuestionCatalog\Domain\Entity\QuestionTheme;
use App\QuestionCatalog\Domain\Repository\QuestionThemeRepository;
use App\QuestionCatalog\Domain\ValueObject\ThemeId;
use App\QuestionCatalog\Infrastructure\Persistence\Doctrine\Type\ThemeIdType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineQuestionThemeRepository implements QuestionThemeRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(QuestionTheme $theme): void
    {
        $this->entityManager->persist($theme);
    }

    public function findById(ThemeId $id): ?QuestionTheme
    {
        return $this->entityManager->find(QuestionTheme::class, $id);
    }

    public function existsByNormalizedName(string $normalizedName): bool
    {
        $rawCount = $this->entityManager->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(QuestionTheme::class, 't')
            ->where('t.normalizedName = :normalizedName')
            ->setParameter('normalizedName', $normalizedName)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($rawCount) && (int) $rawCount > 0;
    }

    public function existsByNormalizedNameExcludingId(string $normalizedName, ThemeId $excludedId): bool
    {
        $rawCount = $this->entityManager->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(QuestionTheme::class, 't')
            ->where('t.normalizedName = :normalizedName')
            ->andWhere('t.id != :excludedId')
            ->setParameter('normalizedName', $normalizedName)
            ->setParameter('excludedId', $excludedId, ThemeIdType::NAME)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($rawCount) && (int) $rawCount > 0;
    }
}
