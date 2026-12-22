<?php

declare(strict_types=1);

define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\import;
use function Castor\io;

import(__DIR__ . '/.castor');

#[AsTask(description: 'Build and start the development stack')]
function start(): void
{
    io()->title('Starting the Symfony Docker stack');

    docker\build();
    docker\up();
}
