<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Persistence\Doctrine;

use App\Interview\Domain\Entity\InterviewAccessSession;
use App\Interview\Domain\Repository\InterviewAccessSessionRepository;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewAccessSessionId;
use App\Interview\Infrastructure\Persistence\Doctrine\Type\AccessTokenHashType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineInterviewAccessSessionRepository implements InterviewAccessSessionRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function save(InterviewAccessSession $session): void
    {
        $this->entityManager->persist($session);
    }

    public function findById(InterviewAccessSessionId $id): ?InterviewAccessSession
    {
        return $this->entityManager->find(InterviewAccessSession::class, $id);
    }

    public function findByTokenHash(AccessTokenHash $tokenHash): ?InterviewAccessSession
    {
        /** @var ?InterviewAccessSession $session */
        $session = $this->entityManager->createQueryBuilder()
            ->select('s', 'a')
            ->from(InterviewAccessSession::class, 's')
            ->innerJoin('s.interviewAccess', 'a')
            ->where('s.tokenHash = :tokenHash')
            ->setParameter('tokenHash', $tokenHash, AccessTokenHashType::NAME)
            ->getQuery()
            ->getOneOrNullResult();

        return $session;
    }

    public function revokeAllActiveByAccessId(InterviewAccessId $accessId, \DateTimeImmutable $revokedAt, string $reason): void
    {
        $utcRevokedAt = $revokedAt->setTimezone(new \DateTimeZone('UTC'));

        $this->entityManager->createQueryBuilder()
            ->update(InterviewAccessSession::class, 's')
            ->set('s.revokedAt', ':revokedAt')
            ->set('s.revocationReason', ':reason')
            ->where('IDENTITY(s.interviewAccess) = :accessId')
            ->andWhere('s.revokedAt IS NULL')
            ->setParameter('revokedAt', $utcRevokedAt, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('reason', $reason)
            ->setParameter('accessId', $accessId->toString())
            ->getQuery()
            ->execute();

        // Keep already-loaded sessions in memory coherent with the bulk revocation in PostgreSQL.
        $unitOfWork = $this->entityManager->getUnitOfWork();
        $identityMap = $unitOfWork->getIdentityMap();
        foreach ($identityMap[InterviewAccessSession::class] ?? [] as $entity) {
            if (
                $entity instanceof InterviewAccessSession
                && $entity->interviewAccess()->id()->equals($accessId)
                && null === $entity->revokedAt()
            ) {
                $this->entityManager->refresh($entity);
            }
        }

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            if (
                $entity instanceof InterviewAccessSession
                && $entity->interviewAccess()->id()->equals($accessId)
                && null === $entity->revokedAt()
            ) {
                $entity->revoke($utcRevokedAt, $reason);
            }
        }
    }
}
