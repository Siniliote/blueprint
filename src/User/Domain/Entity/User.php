<?php

declare(strict_types=1);

namespace App\User\Domain\Entity;

use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\ValueObject\EventId;
use App\User\Domain\Event\UserProfileWasUpdated;
use App\User\Domain\Event\UserWasDeleted;
use App\User\Domain\Event\UserWasRegistered;
use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
#[ORM\Index(name: 'idx_users_created_at', columns: ['created_at'])]
class User extends AggregateRoot
{
    #[ORM\Id]
    #[ORM\Column(type: 'user_id')]
    private UserId $id;

    #[ORM\Column(type: 'email', unique: true)]
    private Email $email;

    #[ORM\Column(type: 'string', length: 100)]
    private string $firstName;

    #[ORM\Column(type: 'string', length: 100)]
    private string $lastName;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        UserId $id,
        Email $email,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id;
        $this->email = $email;
        $this->firstName = trim($firstName);
        $this->lastName = trim($lastName);
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public static function register(
        UserId $id,
        Email $email,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $now,
    ): self {
        $user = new self($id, $email, $firstName, $lastName, $now);

        $user->raise(new UserWasRegistered(
            eventId: EventId::generate(),
            aggregateId: $user->id,
            occurredOn: $now,
            email: $user->email->toString(),
            firstName: $user->firstName,
            lastName: $user->lastName,
        ));

        return $user;
    }

    public function updateProfile(
        Email $email,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $now,
    ): void {
        $normalizedFirstName = trim($firstName);
        $normalizedLastName = trim($lastName);

        if (
            $this->email->equals($email)
            && $this->firstName === $normalizedFirstName
            && $this->lastName === $normalizedLastName
        ) {
            return;
        }

        $this->email = $email;
        $this->firstName = $normalizedFirstName;
        $this->lastName = $normalizedLastName;
        $this->updatedAt = $now;

        $this->raise(new UserProfileWasUpdated(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
            email: $this->email->toString(),
            firstName: $this->firstName,
            lastName: $this->lastName,
        ));
    }

    public function markAsDeleted(\DateTimeImmutable $now): void
    {
        $this->raise(new UserWasDeleted(
            eventId: EventId::generate(),
            aggregateId: $this->id,
            occurredOn: $now,
        ));
    }

    public function id(): UserId
    {
        return $this->id;
    }

    public function email(): Email
    {
        return $this->email;
    }

    public function firstName(): string
    {
        return $this->firstName;
    }

    public function lastName(): string
    {
        return $this->lastName;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
