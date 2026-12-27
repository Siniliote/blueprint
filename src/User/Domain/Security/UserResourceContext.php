<?php

declare(strict_types=1);

namespace App\User\Domain\Security;

use App\Shared\Domain\Security\ResourceContextInterface;
use App\User\Domain\Entity\User;
use App\User\Domain\ValueObject\Email;

final readonly class UserResourceContext implements ResourceContextInterface
{
    /** @var non-empty-string */
    public string $email;

    /** @var non-empty-string */
    public string $emailDomain;

    public function __construct(string $email)
    {
        $normalized = mb_strtolower(trim($email));
        $atPosition = strrpos($normalized, '@');
        if ('' === $normalized || false === $atPosition) {
            throw new \InvalidArgumentException(sprintf('Cannot extract email domain from "%s".', $email));
        }

        $domain = substr($normalized, $atPosition + 1);
        if ('' === $domain) {
            throw new \InvalidArgumentException(sprintf('Cannot extract email domain from "%s".', $email));
        }

        $this->email = $normalized;
        $this->emailDomain = $domain;
    }

    public static function fromUser(User $user): self
    {
        return new self($user->email()->toString());
    }

    public static function fromEmail(Email $email): self
    {
        return new self($email->toString());
    }
}
