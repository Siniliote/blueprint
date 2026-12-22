<?php

declare(strict_types=1);

namespace App\User\Domain\Entity;

use App\User\Domain\ValueObject\Email;
use App\User\Domain\ValueObject\UserId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
class User
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36)]
    private string $id;

    #[ORM\Column(type: 'string', length: 180, unique: true)]
    private string $email;

    #[ORM\Column(type: 'string', length: 100)]
    private string $firstName;

    #[ORM\Column(type: 'string', length: 100)]
    private string $lastName;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        UserId $id,
        Email $email,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $createdAt,
    ) {
        $this->id = $id->toString();
        $this->email = $email->toString();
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
        ?\DateTimeImmutable $now = null,
    ): self {
        return new self($id, $email, $firstName, $lastName, $now ?? new \DateTimeImmutable());
    }

    public function updateProfile(
        Email $email,
        string $firstName,
        string $lastName,
        ?\DateTimeImmutable $now = null,
    ): void {
        $this->email = $email->toString();
        $this->firstName = trim($firstName);
        $this->lastName = trim($lastName);
        $this->updatedAt = $now ?? new \DateTimeImmutable();
    }

    public function id(): UserId
    {
        return UserId::fromString($this->id);
    }

    public function email(): Email
    {
        return Email::fromString($this->email);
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
