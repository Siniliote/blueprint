<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Security;

use App\Shared\Domain\Security\PermissionNodeInterface;
use App\Shared\Domain\Security\PermissionNodeProviderInterface;

final readonly class QuestionCatalogPermissionNodeProvider implements PermissionNodeProviderInterface
{
    /**
     * @return list<PermissionNodeInterface>
     */
    public function provide(): array
    {
        return QuestionCatalogPermissionNode::cases();
    }
}
