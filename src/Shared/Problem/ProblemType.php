<?php

declare(strict_types=1);

namespace App\Shared\Problem;

enum ProblemType: string
{
    case Generic = 'internal_server_error';
    case BadRequest = 'bad_request';
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case ResourceNotFound = 'resource_not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case Conflict = 'conflict';
    case ValidationFailed = 'validation_failed';

    case InvalidUserId = 'invalid_user_id';
    case InvalidEmail = 'invalid_email';
    case UserNotFound = 'user_not_found';
    case UserEmailAlreadyExists = 'user_email_already_exists';

    public function code(): string
    {
        return $this->value;
    }

    public function slug(): ?string
    {
        return match ($this) {
            self::Generic => null,
            default => str_replace('_', '-', $this->value),
        };
    }

    public function status(): int
    {
        return match ($this) {
            self::Generic => 500,
            self::BadRequest, self::InvalidUserId => 400,
            self::Unauthorized => 401,
            self::Forbidden => 403,
            self::ResourceNotFound, self::UserNotFound => 404,
            self::MethodNotAllowed => 405,
            self::Conflict, self::UserEmailAlreadyExists => 409,
            self::ValidationFailed, self::InvalidEmail => 422,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::Generic => 'Internal Server Error',
            self::BadRequest => 'Bad Request',
            self::Unauthorized => 'Unauthorized',
            self::Forbidden => 'Forbidden',
            self::ResourceNotFound => 'Resource Not Found',
            self::MethodNotAllowed => 'Method Not Allowed',
            self::Conflict => 'Conflict',
            self::ValidationFailed => 'Validation Failed',
            self::InvalidUserId => 'Invalid User ID',
            self::InvalidEmail => 'Invalid Email Address',
            self::UserNotFound => 'User Not Found',
            self::UserEmailAlreadyExists => 'User Email Already Exists',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Generic => 'An unexpected internal error occurred while processing the request.',
            self::BadRequest => 'The request is malformed or contains invalid parameters.',
            self::Unauthorized => 'Authentication is required to access this resource.',
            self::Forbidden => 'You do not have permission to perform this action.',
            self::ResourceNotFound => 'The requested resource could not be found.',
            self::MethodNotAllowed => 'The HTTP method used is not allowed for this endpoint.',
            self::Conflict => 'The request conflicts with the current state of the target resource.',
            self::ValidationFailed => 'One or more fields failed input validation. Inspect the errors array for field-level details.',
            self::InvalidUserId => 'The provided user identifier is not a valid UUID.',
            self::InvalidEmail => 'The provided email address does not match a valid email format.',
            self::UserNotFound => 'No user matches the provided identifier.',
            self::UserEmailAlreadyExists => 'A user is already registered with this email address.',
        };
    }

    public static function fromHttpStatus(int $status): self
    {
        return match ($status) {
            400 => self::BadRequest,
            401 => self::Unauthorized,
            403 => self::Forbidden,
            404 => self::ResourceNotFound,
            405 => self::MethodNotAllowed,
            409 => self::Conflict,
            422 => self::ValidationFailed,
            default => self::Generic,
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->slug() === $slug) {
                return $case;
            }
        }

        return null;
    }
}
