<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Problem;

use App\Shared\Problem\ProblemTypeInterface;

enum InterviewProblemType: string implements ProblemTypeInterface
{
    case InvalidCollaboratorId = 'invalid_collaborator_id';
    case InvalidInterviewId = 'invalid_interview_id';
    case InvalidInterviewEntryId = 'invalid_interview_entry_id';
    case InvalidCollaboratorProfile = 'invalid_collaborator_profile';
    case CollaboratorNotFound = 'collaborator_not_found';
    case InterviewNotFound = 'interview_not_found';
    case CollaboratorNameAlreadyExists = 'collaborator_name_already_exists';
    case InterviewAlreadyExistsForPeriod = 'interview_already_exists_for_period';
    case InvalidCollaboratorName = 'invalid_collaborator_name';
    case InvalidInterviewPeriod = 'invalid_interview_period';

    public function code(): string
    {
        return $this->value;
    }

    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }

    public function status(): int
    {
        return match ($this) {
            self::InvalidCollaboratorId,
            self::InvalidInterviewId,
            self::InvalidInterviewEntryId,
            self::InvalidCollaboratorProfile => 400,
            self::CollaboratorNotFound,
            self::InterviewNotFound => 404,
            self::CollaboratorNameAlreadyExists,
            self::InterviewAlreadyExistsForPeriod => 409,
            self::InvalidCollaboratorName,
            self::InvalidInterviewPeriod => 422,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::InvalidCollaboratorId => 'Invalid Collaborator ID',
            self::InvalidInterviewId => 'Invalid Interview ID',
            self::InvalidInterviewEntryId => 'Invalid Interview Entry ID',
            self::InvalidCollaboratorProfile => 'Invalid Collaborator Profile',
            self::CollaboratorNotFound => 'Collaborator Not Found',
            self::InterviewNotFound => 'Interview Not Found',
            self::CollaboratorNameAlreadyExists => 'Collaborator Name Already Exists',
            self::InterviewAlreadyExistsForPeriod => 'Interview Already Exists For Period',
            self::InvalidCollaboratorName => 'Invalid Collaborator Name',
            self::InvalidInterviewPeriod => 'Invalid Interview Period',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::InvalidCollaboratorId => 'The provided collaborator identifier is not a valid UUID.',
            self::InvalidInterviewId => 'The provided interview identifier is not a valid UUID.',
            self::InvalidInterviewEntryId => 'The provided interview question entry identifier is not a valid UUID.',
            self::InvalidCollaboratorProfile => 'The provided collaborator profile is not supported. Expected BACK or FRONT.',
            self::CollaboratorNotFound => 'No collaborator matches the provided identifier.',
            self::InterviewNotFound => 'No interview matches the provided identifier.',
            self::CollaboratorNameAlreadyExists => 'A collaborator with this normalized name already exists.',
            self::InterviewAlreadyExistsForPeriod => 'An interview already exists for this collaborator and normalized period.',
            self::InvalidCollaboratorName => 'The provided collaborator name is empty or exceeds the maximum length.',
            self::InvalidInterviewPeriod => 'The provided interview period is empty or exceeds the maximum length.',
        };
    }
}
