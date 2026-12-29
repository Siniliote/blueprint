<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Persistence\Doctrine;

use App\QuestionCatalog\Domain\Entity\Question;
use App\QuestionCatalog\Domain\Repository\QuestionRepository;
use App\QuestionCatalog\Domain\ValueObject\QuestionId;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineQuestionRepository implements QuestionRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(Question $question): void
    {
        $this->entityManager->persist($question);
    }

    public function findById(QuestionId $id): ?Question
    {
        return $this->entityManager->find(Question::class, $id);
    }
}
