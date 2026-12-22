<?php

declare(strict_types=1);

use Castor\Attribute\AsContext;
use Castor\Context;

#[AsContext(default: true)]
function create_default_context(): Context
{
    return new Context(
        data: [
            'php_service' => 'php',
        ],
        pty: posix_isatty(\STDOUT),
    );
}
