<?php

declare(strict_types=1);

namespace App\User\Domain\Security;

use App\Shared\Domain\Security\SecurityScopeInterface;

final readonly class EmailDomainScope implements SecurityScopeInterface
{
    /** @var non-empty-string */
    public string $domain;

    public function __construct(string $domain)
    {
        $normalized = ltrim(mb_strtolower(trim($domain)), '@');
        if ('' === $normalized) {
            throw new \InvalidArgumentException('Email domain scope cannot be empty.');
        }

        $this->domain = $normalized;
    }

    public static function fromString(string $domain): self
    {
        return new self($domain);
    }

    public function allowsDomain(string $emailDomain): bool
    {
        return $this->domain === ltrim(mb_strtolower(trim($emailDomain)), '@');
    }
}
