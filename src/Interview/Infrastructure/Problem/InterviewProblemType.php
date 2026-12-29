<?php

declare(strict_types=1);

namespace App\Interview\Infrastructure\Problem;

use App\Shared\Problem\ProblemTypeInterface;

enum InterviewProblemType: string implements ProblemTypeInterface
{
    case InvalidCollaboratorId = 'invalid_collaborator_id';
    case InvalidInterviewId = 'invalid_interview_id';
    case InvalidInterviewEntryId = 'invalid_interview_entry_id';
    case InvalidInterviewAccessId = 'invalid_interview_access_id';
    case InvalidInterviewAccessEventId = 'invalid_interview_access_event_id';
    case InvalidInterviewAccessSessionId = 'invalid_interview_access_session_id';
    case InvalidCollaboratorProfile = 'invalid_collaborator_profile';
    case CollaboratorNotFound = 'collaborator_not_found';
    case InterviewNotFound = 'interview_not_found';
    case InterviewEntryNotFound = 'interview_entry_not_found';
    case CollaboratorNameAlreadyExists = 'collaborator_name_already_exists';
    case InterviewAlreadyExistsForPeriod = 'interview_already_exists_for_period';
    case InterviewAccessNotActive = 'interview_access_not_active';
    case InterviewAccessAlreadyExists = 'interview_access_already_exists';
    case InterviewNotEditable = 'interview_not_editable';
    case InvalidCollaboratorName = 'invalid_collaborator_name';
    case InvalidInterviewPeriod = 'invalid_interview_period';
    case InvalidAccessPassword = 'invalid_access_password';
    case InvalidAccessExpiration = 'invalid_access_expiration';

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
            self::InvalidInterviewAccessId,
            self::InvalidInterviewAccessEventId,
            self::InvalidInterviewAccessSessionId,
            self::InvalidCollaboratorProfile => 400,
            self::CollaboratorNotFound,
            self::InterviewNotFound,
            self::InterviewEntryNotFound => 404,
            self::CollaboratorNameAlreadyExists,
            self::InterviewAlreadyExistsForPeriod,
            self::InterviewAccessNotActive,
            self::InterviewAccessAlreadyExists,
            self::InterviewNotEditable => 409,
            self::InvalidCollaboratorName,
            self::InvalidInterviewPeriod,
            self::InvalidAccessPassword,
            self::InvalidAccessExpiration => 422,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::InvalidCollaboratorId => 'Invalid Collaborator ID',
            self::InvalidInterviewId => 'Invalid Interview ID',
            self::InvalidInterviewEntryId => 'Invalid Interview Entry ID',
            self::InvalidInterviewAccessId => 'Invalid Interview Access ID',
            self::InvalidInterviewAccessEventId => 'Invalid Interview Access Event ID',
            self::InvalidInterviewAccessSessionId => 'Invalid Interview Access Session ID',
            self::InvalidCollaboratorProfile => 'Invalid Collaborator Profile',
            self::CollaboratorNotFound => 'Collaborator Not Found',
            self::InterviewNotFound => 'Interview Not Found',
            self::InterviewEntryNotFound => 'Interview Entry Not Found',
            self::CollaboratorNameAlreadyExists => 'Collaborator Name Already Exists',
            self::InterviewAlreadyExistsForPeriod => 'Interview Already Exists For Period',
            self::InterviewAccessNotActive => 'Interview Access Not Active',
            self::InterviewAccessAlreadyExists => 'Interview Access Already Exists',
            self::InterviewNotEditable => 'Interview Not Editable',
            self::InvalidCollaboratorName => 'Invalid Collaborator Name',
            self::InvalidInterviewPeriod => 'Invalid Interview Period',
            self::InvalidAccessPassword => 'Invalid Access Password',
            self::InvalidAccessExpiration => 'Invalid Access Expiration',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::InvalidCollaboratorId => 'The provided collaborator identifier is not a valid UUID.',
            self::InvalidInterviewId => 'The provided interview identifier is not a valid UUID.',
            self::InvalidInterviewEntryId => 'The provided interview question entry identifier is not a valid UUID.',
            self::InvalidInterviewAccessId => 'The provided interview access identifier is not a valid UUID.',
            self::InvalidInterviewAccessEventId => 'The provided interview access event identifier is not a valid UUID.',
            self::InvalidInterviewAccessSessionId => 'The provided interview access session identifier is not a valid UUID.',
            self::InvalidCollaboratorProfile => 'The provided collaborator profile is not supported. Expected BACK or FRONT.',
            self::CollaboratorNotFound => 'No collaborator matches the provided identifier.',
            self::InterviewNotFound => 'No interview matches the provided identifier.',
            self::InterviewEntryNotFound => 'No interview question entry matches the provided identifier.',
            self::CollaboratorNameAlreadyExists => 'A collaborator with this normalized name already exists.',
            self::InterviewAlreadyExistsForPeriod => 'An interview already exists for this collaborator and normalized period.',
            self::InterviewAccessNotActive => 'The interview access does not exist or is not currently active.',
            self::InterviewAccessAlreadyExists => 'An access already exists for this interview. Use regeneration instead.',
            self::InterviewNotEditable => 'The interview is no longer editable for collaborator preparation.',
            self::InvalidCollaboratorName => 'The provided collaborator name is empty or exceeds the maximum length.',
            self::InvalidInterviewPeriod => 'The provided interview period is empty or exceeds the maximum length.',
            self::InvalidAccessPassword => 'The provided access password is empty, too short, or exceeds the maximum length.',
            self::InvalidAccessExpiration => 'The provided access expiration date is invalid or not strictly in the future.',
        };
    }
}
