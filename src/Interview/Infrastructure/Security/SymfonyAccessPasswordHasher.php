<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Security;

use App\Interview\Domain\Service\AccessPasswordHasherInterface;
use App\Interview\Domain\ValueObject\AccessPassword;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class SymfonyAccessPasswordHasher implements AccessPasswordHasherInterface
{
    public const string HASHER_NAME = 'interview_access';

    public function __construct(
        private PasswordHasherFactoryInterface $passwordHasherFactory,
    ) {
    }

    public function hash(AccessPassword $password): string
    {
        return $this->passwordHasherFactory
            ->getPasswordHasher(self::HASHER_NAME)
            ->hash($password->plainValue());
    }
}
