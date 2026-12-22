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

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run PHPStan static analysis', aliases: ['phpstan'])]
function phpstan(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Running PHPStan');

    \docker_exec(['vendor/bin/phpstan', 'analyse', ...$rawTokens]);
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Check coding standards with PHP-CS-Fixer (dry-run)', aliases: ['cs', 'cs-check'])]
function cs(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Checking coding standards (PHP-CS-Fixer)');

    \docker_exec(['vendor/bin/php-cs-fixer', 'check', '--diff', ...$rawTokens]);
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Fix coding standards with PHP-CS-Fixer', aliases: ['cs-fix'])]
function cs_fix(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Fixing coding standards (PHP-CS-Fixer)');

    \docker_exec(['vendor/bin/php-cs-fixer', 'fix', ...$rawTokens]);
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run Infection mutation testing', aliases: ['infection'])]
function infection(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Running Infection mutation tests');

    \docker_exec(
        ['vendor/bin/infection', ...$rawTokens],
        env: [
            'APP_ENV' => 'test',
            'XDEBUG_MODE' => 'coverage',
        ],
    );
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Check architecture rules with PHPArkitect', aliases: ['arkitect', 'phparkitect'])]
function arkitect(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Running PHPArkitect');

    \docker_exec(['vendor/bin/phparkitect', 'check', ...$rawTokens]);
}

#[AsTask(description: 'Run Symfony linters (container, YAML, Twig) and Doctrine schema validation', aliases: ['lint'])]
function lint(): void
{
    io()->section('Running Symfony linters');

    \docker_exec(['php', 'bin/console', 'lint:container']);
    \docker_exec(['php', 'bin/console', 'lint:yaml', 'config/']);
    \docker_exec(['php', 'bin/console', 'lint:twig', 'templates/']);
    \docker_exec(['php', 'bin/console', 'doctrine:schema:validate', '--skip-sync']);
}

#[AsTask(description: 'Run all QA checks (CS, PHPStan, PHPArkitect, linters, PHPUnit)', aliases: ['qa'])]
function all(): void
{
    io()->title('Running QA suite');

    cs();
    phpstan();
    arkitect();
    lint();
    test();
}
