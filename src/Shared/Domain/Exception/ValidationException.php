<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

final class ValidationException extends \DomainException
{
    /** @var array<string, string> */
    private array $errors;

    /**
     * @param array<string, string> $errors
     */
    public function __construct(
        string $message = 'One or more fields failed validation.',
        array $errors = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
        $this->errors = $errors;
    }

    /**
     * @param array<string, string|\Throwable> $errors
     */
    public static function fromErrors(array $errors): self
    {
        $normalized = [];

        foreach ($errors as $field => $error) {
            $normalized[$field] = $error instanceof \Throwable ? $error->getMessage() : $error;
        }

        return new self('One or more fields failed validation.', $normalized);
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}
