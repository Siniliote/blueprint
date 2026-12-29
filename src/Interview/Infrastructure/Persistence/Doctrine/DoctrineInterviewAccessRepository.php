<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Repository\InterviewAccessRepository;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\AccessTokenHashType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineInterviewAccessRepository implements InterviewAccessRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(InterviewAccess $access): void
    {
        $this->entityManager->persist($access);
    }

    public function findByInterviewId(InterviewId $interviewId): ?InterviewAccess
    {
        /** @var ?InterviewAccess $access */
        $access = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(InterviewAccess::class, 'a')
            ->where('IDENTITY(a.interview) = :interviewId')
            ->setParameter('interviewId', $interviewId->toString())
            ->getQuery()
            ->getOneOrNullResult();

        return $access;
    }

    /** @api */
    public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccess
    {
        /** @var ?InterviewAccess $access */
        $access = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(InterviewAccess::class, 'a')
            ->where('a.tokenHash = :tokenHash')
            ->setParameter('tokenHash', $tokenHash, AccessTokenHashType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $access;
    }
}
