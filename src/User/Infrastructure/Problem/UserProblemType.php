<?php

declare(strict_types=1);

namespace App\User\Infrastructure\Problem;

use App\Shared\Problem\ProblemTypeInterface;

enum UserProblemType: string implements ProblemTypeInterface
{
    case InvalidUserId = 'invalid_user_id';
    case InvalidEmail = 'invalid_email';
    case UserNotFound = 'user_not_found';
    case UserEmailAlreadyExists = 'user_email_already_exists';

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
            self::InvalidUserId => 400,
            self::UserNotFound => 404,
            self::UserEmailAlreadyExists => 409,
            self::InvalidEmail => 422,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::InvalidUserId => 'Invalid User ID',
            self::InvalidEmail => 'Invalid Email Address',
            self::UserNotFound => 'User Not Found',
            self::UserEmailAlreadyExists => 'User Email Already Exists',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::InvalidUserId => 'The provided user identifier is not a valid UUID.',
            self::InvalidEmail => 'The provided email address does not match a valid email format.',
            self::UserNotFound => 'No user matches the provided identifier.',
            self::UserEmailAlreadyExists => 'A user is already registered with this email address.',
        };
    }
}
