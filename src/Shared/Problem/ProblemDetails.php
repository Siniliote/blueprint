<?php

declare(strict_types=1);

namespace App\Shared\Problem;

/**
 * Immutable RFC 9457 Problem Details Value Object.
 */
final readonly class ProblemDetails
{
    public const string CONTENT_TYPE = 'application/problem+json';

    private const array RESERVED_KEYS = ['type', 'title', 'status', 'detail', 'instance', 'code', 'errors'];

    /**
     * @param list<ValidationError> $errors
     * @param array<string, mixed>  $extensions
     */
    public function __construct(
        public string $type,
        public string $title,
        public int $status,
        public string $code,
        public ?string $detail = null,
        public ?string $instance = null,
        public array $errors = [],
        public array $extensions = [],
    ) {
    }

    /** @api */
    public function withInstance(string $instance): self
    {
        return new self(
            type: $this->type,
            title: $this->title,
            status: $this->status,
            code: $this->code,
            detail: $this->detail,
            instance: $instance,
            errors: $this->errors,
            extensions: $this->extensions,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->type,
            'title' => $this->title,
            'status' => $this->status,
            'code' => $this->code,
        ];

        if (null !== $this->detail && '' !== $this->detail) {
            $data['detail'] = $this->detail;
        }

        if (null !== $this->instance && '' !== $this->instance) {
            $data['instance'] = $this->instance;
        }

        if ([] !== $this->errors) {
            $data['errors'] = array_map(
                static fn (ValidationError $error): array => $error->toArray(),
                $this->errors,
            );
        }

        foreach ($this->extensions as $key => $value) {
            if (!\in_array($key, self::RESERVED_KEYS, true)) {
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
