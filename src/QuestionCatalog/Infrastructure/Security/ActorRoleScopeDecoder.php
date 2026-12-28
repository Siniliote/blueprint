<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Infrastructure\Security;

use App\QuestionCatalog\Domain\Security\ActorRoleScope;
use App\QuestionCatalog\Domain\ValueObject\ActorRole;
use App\Shared\Infrastructure\Security\SecurityScopeDecoderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final readonly class ActorRoleScopeDecoder implements SecurityScopeDecoderInterface
{
    public const string HEADER = 'X-Auth-Role';

    public function decode(Request $request): ?ActorRoleScope
    {
        if (!$request->headers->has(self::HEADER)) {
            return null;
        }

        $values = $request->headers->all(self::HEADER);
        if (1 !== \count($values) || !\is_string($values[0])) {
            throw new CustomUserMessageAuthenticationException('Invalid authentication actor role scope.');
        }

        $role = ActorRole::tryFrom($values[0]);
        if (null === $role) {
            throw new CustomUserMessageAuthenticationException('Invalid authentication actor role scope.');
        }

        return new ActorRoleScope($role);
    }
}
