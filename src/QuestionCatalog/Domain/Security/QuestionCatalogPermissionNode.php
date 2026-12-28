<?php

declare(strict_types=1);

namespace App\QuestionCatalog\Domain\Security;

use App\Shared\Domain\Security\PermissionNodeInterface;

enum QuestionCatalogPermissionNode: string implements PermissionNodeInterface
{
    case QuestionTheme = 'question_theme';
    case Question = 'question';
    case QuestionTemplate = 'question_template';

    public function value(): string
    {
        return $this->value;
    }
}
