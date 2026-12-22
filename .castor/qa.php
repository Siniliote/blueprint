<?php

declare(strict_types=1);

namespace qa;

use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;

use function Castor\io;

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run PHPUnit tests in the test environment', aliases: ['test', 'phpunit'])]
function test(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Running PHPUnit tests');

    \docker_exec(['bin/phpunit', ...$rawTokens], env: ['APP_ENV' => 'test']);
}
