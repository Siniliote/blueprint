<?php

declare(strict_types=1);

namespace App\Shared\Problem;

interface ProblemTypeInterface
{
    public function code(): string;

    public function slug(): ?string;

    public function status(): int;

    public function title(): string;

    public function description(): string;
}
