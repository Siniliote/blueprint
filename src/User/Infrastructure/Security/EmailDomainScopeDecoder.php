<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Security;

use App\Shared\Infrastructure\Security\SecurityScopeDecoderInterface;
use App\User\Domain\Security\EmailDomainScope;
use Symfony\Component\HttpFoundation\Request;

final readonly class EmailDomainScopeDecoder implements SecurityScopeDecoderInterface
{
    public const string HEADER = 'X-Auth-Email-Domain';

    public function decode(Request $request): ?EmailDomainScope
    {
        $rawDomain = $request->headers->get(self::HEADER);
        if (null === $rawDomain) {
            return null;
        }

        $normalized = ltrim(mb_strtolower(trim($rawDomain)), '@');
        if ('' === $normalized) {
            return null;
        }

        return new EmailDomainScope($normalized);
    }
}
