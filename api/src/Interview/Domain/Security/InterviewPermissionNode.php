<?php

declare(strict_types=1);

namespace App\Interview\Domain\Security;

use App\Shared\Domain\Security\PermissionNodeInterface;

enum InterviewPermissionNode: string implements PermissionNodeInterface
{
    case Collaborator = 'collaborator';
    case Interview = 'interview';
    case InterviewAccess = 'interview_access';
    case CollaboratorInterview = 'collaborator_interview';

    public function value(): string
    {
        return $this->value;
    }
}
