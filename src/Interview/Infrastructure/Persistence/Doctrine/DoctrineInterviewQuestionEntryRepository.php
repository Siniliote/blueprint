<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Domain\Entity\InterviewQuestionEntry;
use App\Interview\Domain\Repository\InterviewQuestionEntryRepository;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewQuestionEntryId;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\InterviewQuestionEntryIdType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineInterviewQuestionEntryRepository implements InterviewQuestionEntryRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(InterviewQuestionEntry $entry): void
    {
        $this->entityManager->persist($entry);
    }

    public function findByIdAndInterviewId(InterviewQuestionEntryId $entryId, InterviewId $interviewId): ?InterviewQuestionEntry
    {
        /** @var ?InterviewQuestionEntry $entry */
        $entry = $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from(InterviewQuestionEntry::class, 'e')
            ->where('e.id = :entryId')
            ->andWhere('IDENTITY(e.interview) = :interviewId')
            ->setParameter('entryId', $entryId, InterviewQuestionEntryIdType::NAME)
            ->setParameter('interviewId', $interviewId->toString())
            ->getQuery()
            ->getOneOrNullResult();

        return $entry;
    }
}
