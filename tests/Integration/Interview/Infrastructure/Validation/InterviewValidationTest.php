<?php

declare(strict_types=1);

namespace App\Tests\Integration\Interview\Infrastructure\Validation;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Entity\Interview;
use App\Interview\Domain\Entity\InterviewAccess;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\AccessTokenHash;
use App\Interview\Domain\ValueObject\CollaboratorId;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use App\Interview\Domain\ValueObject\InterviewAccessId;
use App\Interview\Domain\ValueObject\InterviewId;
use App\Interview\Domain\ValueObject\InterviewPeriod;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class InterviewValidationTest extends KernelTestCase
{
    public function testExtendsValidationForValidatesCollaboratorAndInterviewEntities(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $validator = $container->get(ValidatorInterface::class);
        $idGenerator = $container->get(InterviewIdGenerator::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $collaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Alice Martin'),
            CollaboratorProfile::BACK,
            $now,
        );
        self::assertCount(0, $validator->validate($collaborator));

        $interview = Interview::open(
            InterviewId::generate(),
            $collaborator,
            InterviewPeriod::fromString('S1 2026'),
            $now,
            [],
            $idGenerator,
            $now,
        );
        self::assertCount(0, $validator->validate($interview));

        $collabRef = new \ReflectionClass(Collaborator::class);
        $collabRef->getProperty('displayName')->setValue($collaborator, CollaboratorName::fromPersistence(''));
        $collabRef->getProperty('normalizedName')->setValue($collaborator, '');

        $collabViolations = $validator->validate($collaborator);
        self::assertCount(2, $collabViolations);
        self::assertSame('displayName', $collabViolations->get(0)->getPropertyPath());
        self::assertSame('normalizedName', $collabViolations->get(1)->getPropertyPath());

        $interviewRef = new \ReflectionClass(Interview::class);
        $interviewRef->getProperty('period')->setValue($interview, InterviewPeriod::fromPersistence(''));
        $interviewRef->getProperty('normalizedPeriod')->setValue($interview, '');

        $interviewViolations = $validator->validate($interview);
        self::assertCount(2, $interviewViolations);
        self::assertSame('period', $interviewViolations->get(0)->getPropertyPath());
        self::assertSame('normalizedPeriod', $interviewViolations->get(1)->getPropertyPath());

        $access = InterviewAccess::generate(
            InterviewAccessId::generate(),
            $interview,
            AccessTokenHash::fromString(hash('sha256', 'valid-token')),
            'hashed-password',
            null,
            $now,
        );
        self::assertCount(0, $validator->validate($access));

        $accessRef = new \ReflectionClass(InterviewAccess::class);
        $accessRef->getProperty('passwordHash')->setValue($access, '');
        $accessRef->getProperty('credentialVersion')->setValue($access, 0);

        $accessViolations = $validator->validate($access);
        self::assertCount(2, $accessViolations);
        self::assertSame('passwordHash', $accessViolations->get(0)->getPropertyPath());
        self::assertSame('credentialVersion', $accessViolations->get(1)->getPropertyPath());
    }

    public function testEntityValidationListenerRejectsInvalidEntitiesOnDoctrineFlush(): void
    {
        self::bootKernel();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTimeImmutable('2026-03-01T10:00:00+00:00');

        $invalidCollaborator = Collaborator::create(
            CollaboratorId::generate(),
            CollaboratorName::fromString('Valid Name'),
            CollaboratorProfile::BACK,
            $now,
        );
        (new \ReflectionClass(Collaborator::class))
            ->getProperty('normalizedName')
            ->setValue($invalidCollaborator, '');

        try {
            $em->persist($invalidCollaborator);
            $em->flush();
            self::fail('Expected ValidationFailedException to be thrown on prePersist.');
        } catch (ValidationFailedException $exception) {
            self::assertCount(1, $exception->getViolations());
            self::assertSame('normalizedName', $exception->getViolations()->get(0)->getPropertyPath());
        }
    }
}
