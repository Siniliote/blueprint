<?php

declare(strict_types=1);

namespace App\Shared\Problem;

final readonly class ValidationError
{
    public function __construct(
        public string $pointer,
        public string $detail,
        public ?string $code = null,
    ) {
    }

    /**
     * @return array{pointer: string, detail: string, code?: string}
     */
    public function toArray(): array
    {
        $data = [
            'pointer' => $this->pointer,
            'detail' => $this->detail,
        ];

        if (null !== $this->code && '' !== $this->code) {
            $data['code'] = $this->code;
        }

        return $data;
    }
}
