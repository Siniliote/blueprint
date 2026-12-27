<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Security;

use App\Shared\Infrastructure\Security\SecurityScopeDecoderInterface;
use App\User\Domain\Security\EmailDomainScope;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final readonly class EmailDomainScopeDecoder implements SecurityScopeDecoderInterface
{
    public const string HEADER = 'X-Auth-Email-Domain';

    public function decode(Request $request): ?EmailDomainScope
    {
        if (!$request->headers->has(self::HEADER)) {
            return null;
        }

        $rawDomain = $request->headers->get(self::HEADER);
        $normalized = ltrim(mb_strtolower(trim((string) $rawDomain)), '@');
        if ('' === $normalized) {
            throw new CustomUserMessageAuthenticationException('Invalid authentication email domain scope.');
        }

        return new EmailDomainScope($normalized);
    }
}
