<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * RFC 9457 Problem Details for HTTP APIs.
 *
 * @implements \ArrayAccess<string, mixed>
 */
final class ApiProblem implements \JsonSerializable, \ArrayAccess
{
    public const string CONTENT_TYPE_JSON = 'application/problem+json';
    public const string DEFAULT_TYPE = 'about:blank';

    private const array RESERVED_KEYS = ['type', 'title', 'status', 'detail', 'instance'];

    /** @var array<string, mixed> */
    private array $extensions = [];

    public function __construct(
        private string $title = '',
        private string $type = self::DEFAULT_TYPE,
        private ?int $status = null,
        private ?string $detail = null,
        private ?string $instance = null,
    ) {
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getType(): string
    {
        return '' !== $this->type ? $this->type : self::DEFAULT_TYPE;
    }

    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getStatus(): ?int
    {
        return $this->status;
    }

    public function setStatus(int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getDetail(): ?string
    {
        return $this->detail;
    }

    public function setDetail(string $detail): self
    {
        $this->detail = $detail;

        return $this;
    }

    public function getInstance(): ?string
    {
        return $this->instance;
    }

    public function setInstance(string $instance): self
    {
        $this->instance = $instance;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'type' => $this->getType(),
            'title' => $this->title,
        ];

        if (null !== $this->status) {
            $data['status'] = $this->status;
        }

        if (null !== $this->detail && '' !== $this->detail) {
            $data['detail'] = $this->detail;
        }

        if (null !== $this->instance && '' !== $this->instance) {
            $data['instance'] = $this->instance;
        }

        foreach ($this->extensions as $key => $value) {
            if (!\in_array($key, self::RESERVED_KEYS, true)) {
                $data[$key] = $value;
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function asJson(bool $pretty = false): string
    {
        $flags = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES;

        if ($pretty) {
            $flags |= \JSON_PRETTY_PRINT;
        }

        return json_encode($this->toArray(), $flags);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->extensions[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->extensions[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (!\is_string($offset) || '' === $offset) {
            throw new \InvalidArgumentException('Extension key must be a non-empty string.');
        }

        if (\in_array($offset, self::RESERVED_KEYS, true)) {
            throw new \InvalidArgumentException(sprintf('Cannot overwrite reserved RFC 9457 key "%s".', $offset));
        }

        $this->extensions[$offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->extensions[$offset]);
    }
}
