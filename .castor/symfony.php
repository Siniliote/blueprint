<?php

declare(strict_types=1);

namespace symfony;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;

use function Castor\io;

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run a Symfony console command (e.g. castor sf about)', aliases: ['sf', 'console'])]
function console(#[AsRawTokens] array $rawTokens = []): void
{
    \docker_exec(['php', 'bin/console', ...$rawTokens]);
}

#[AsTask(description: 'Clear the Symfony cache', aliases: ['cc'])]
function cache_clear(): void
{
    io()->section('Clearing Symfony cache');

    console(['cache:clear']);
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run a Composer command inside the PHP container', aliases: ['composer'])]
function composer(#[AsRawTokens] array $rawTokens = []): void
{
    \docker_exec(['composer', ...$rawTokens]);
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run a Symfony AI Mate command inside the PHP container', aliases: ['mate'])]
function mate(#[AsRawTokens] array $rawTokens = []): void
{
    \docker_exec(['php', 'vendor/bin/mate', ...$rawTokens]);
}

#[AsTask(description: 'Install PHP dependencies with Composer', aliases: ['install', 'vendor'])]
function install(
    #[AsOption(description: 'Skip dev dependencies (production mode)')]
    bool $noDev = false,
): void {
    io()->section('Installing Composer dependencies');

    $command = ['install', '--prefer-dist', '--no-progress', '--no-interaction'];

    if ($noDev) {
        $command[] = '--no-dev';
        $command[] = '--no-scripts';
    }

    composer($command);
}
