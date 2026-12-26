<?php

use App\Kernel;

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context): Kernel {
    $env = \is_string($context['APP_ENV'] ?? null) ? $context['APP_ENV'] : 'prod';

    return new Kernel($env, (bool) ($context['APP_DEBUG'] ?? false));
};
