<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Repository\InterviewRepository;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\InterviewId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineInterviewRepository implements InterviewRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(Interview $interview): void
    {
        $this->entityManager->persist($interview);

        foreach ($interview->entries() as $entry) {
            $this->entityManager->persist($entry);
        }
    }

    /** @api */
    public function findById(InterviewId $id): ?Interview
    {
        return $this->entityManager->find(Interview::class, $id);
    }

    public function existsByCollaboratorAndNormalizedPeriod(CollaboratorId $collaboratorId, string $normalizedPeriod): bool
    {
        $rawCount = $this->entityManager->createQueryBuilder()
            ->select('COUNT(i.id)')
            ->from(Interview::class, 'i')
            ->where('IDENTITY(i.collaborator) = :collaboratorId')
            ->andWhere('i.normalizedPeriod = :normalizedPeriod')
            ->setParameter('collaboratorId', $collaboratorId->toString())
            ->setParameter('normalizedPeriod', $normalizedPeriod)
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($rawCount) && (int) $rawCount > 0;
    }
}
