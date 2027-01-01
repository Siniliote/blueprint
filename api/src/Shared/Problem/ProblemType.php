<?php

declare(strict_types=1);

namespace App\Shared\Problem;

enum ProblemType: string implements ProblemTypeInterface
{
    case Generic = 'internal_server_error';
    case BadRequest = 'bad_request';
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case ResourceNotFound = 'resource_not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case Conflict = 'conflict';
    case UnsupportedMediaType = 'unsupported_media_type';
    case ValidationFailed = 'validation_failed';
    case TooManyRequests = 'too_many_requests';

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
            self::BadRequest => 400,
            self::Unauthorized => 401,
            self::Forbidden => 403,
            self::ResourceNotFound => 404,
            self::MethodNotAllowed => 405,
            self::Conflict => 409,
            self::UnsupportedMediaType => 415,
            self::ValidationFailed => 422,
            self::TooManyRequests => 429,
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
            self::UnsupportedMediaType => 'Unsupported Media Type',
            self::ValidationFailed => 'Validation Failed',
            self::TooManyRequests => 'Too Many Requests',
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
            self::UnsupportedMediaType => 'The request Content-Type header is missing or not supported by this endpoint.',
            self::ValidationFailed => 'One or more fields failed input validation. Inspect the errors array for field-level details.',
            self::TooManyRequests => 'Too many requests have been sent in a given amount of time. Retry after the duration indicated in the Retry-After header.',
        };
    }

    public static function tryFromHttpStatus(int $status): ?self
    {
        return match ($status) {
            400 => self::BadRequest,
            401 => self::Unauthorized,
            403 => self::Forbidden,
            404 => self::ResourceNotFound,
            405 => self::MethodNotAllowed,
            409 => self::Conflict,
            415 => self::UnsupportedMediaType,
            422 => self::ValidationFailed,
            429 => self::TooManyRequests,
            default => null,
        };
    }
}
