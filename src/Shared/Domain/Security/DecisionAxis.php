<?php

declare(strict_types=1);

namespace App\Shared\Domain\Security;

enum DecisionAxis: string
{
    case Rbac = 'rbac';
    case Scope = 'scope';
    case Engine = 'engine';
}
