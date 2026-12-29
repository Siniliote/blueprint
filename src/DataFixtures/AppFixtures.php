<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Interview\Domain\Entity\Collaborator;
use App\Interview\Domain\Repository\CollaboratorRepository;
use App\Interview\Domain\Service\InterviewIdGenerator;
use App\Interview\Domain\ValueObject\CollaboratorName;
use App\Interview\Domain\ValueObject\CollaboratorProfile;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Psr\Clock\ClockInterface;

final class AppFixtures extends Fixture
{
    /**
     * @var list<array{name: string, profile: CollaboratorProfile}>
     */
    private const array TEAM_COLLABORATORS = [
        ['name' => 'Caro', 'profile' => CollaboratorProfile::BACK],
        ['name' => 'Kevin', 'profile' => CollaboratorProfile::BACK],
        ['name' => 'Gabriele', 'profile' => CollaboratorProfile::BACK],
        ['name' => 'Quentin', 'profile' => CollaboratorProfile::FRONT],
    ];

    public function __construct(
        private readonly CollaboratorRepository $collaboratorRepository,
        private readonly InterviewIdGenerator $idGenerator,
        private readonly ClockInterface $clock,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $now = $this->clock->now();

        foreach (self::TEAM_COLLABORATORS as $member) {
            $displayName = CollaboratorName::create($member['name'])->valueOrThrow();

            if ($this->collaboratorRepository->existsByNormalizedName($displayName->normalized())) {
                continue;
            }

            $collaborator = Collaborator::create(
                id: $this->idGenerator->nextCollaboratorId(),
                displayName: $displayName,
                profile: $member['profile'],
                now: $now,
            );

            $manager->persist($collaborator);
        }

        $manager->flush();
    }
}
