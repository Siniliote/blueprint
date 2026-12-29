<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Repository\CollaboratorRepository;
use App\Interview\Domain\ValueObject\CollaboratorId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineCollaboratorRepository implements CollaboratorRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(Collaborator $collaborator): void
    {
        $this->entityManager->persist($collaborator);
    }

    public function findById(CollaboratorId $id): ?Collaborator
    {
        return $this->entityManager->find(Collaborator::class, $id);
    }

    public function existsByNormalizedName(string $normalizedName): bool
    {
        $rawCount = $this->entityManager->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(Collaborator::class, 'c')
            ->where('c.normalizedName = :normalizedName')
            ->setParameter('normalizedName', $normalizedName)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($rawCount) && (int) $rawCount > 0;
    }
}
