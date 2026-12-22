<?php

declare(strict_types=1);

namespace db;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\io;

#[AsTask(description: 'Run Doctrine database migrations', aliases: ['migrate'])]
function migrate(
    #[AsOption(description: 'Symfony environment (dev, test, prod)')]
    string $env = 'dev',
): void {
    io()->section(sprintf('Running Doctrine migrations (%s)', $env));

    \docker_exec(['php', 'bin/console', 'doctrine:migrations:migrate', '--no-interaction', '--env=' . $env]);
}

#[AsTask(description: 'Load Doctrine fixtures', aliases: ['fixtures'])]
function fixtures(
    #[AsOption(description: 'Symfony environment (dev, test)')]
    string $env = 'dev',
    #[AsOption(description: 'Append data instead of purging the database')]
    bool $append = false,
): void {
    io()->section(sprintf('Loading Doctrine fixtures (%s)', $env));

    $command = ['php', 'bin/console', 'doctrine:fixtures:load', '--no-interaction', '--env=' . $env];

    if ($append) {
        $command[] = '--append';
    }

    \docker_exec($command);
}

#[AsTask(description: 'Drop, recreate, migrate and load fixtures into the database', aliases: ['db-reset'])]
function reset(
    #[AsOption(description: 'Symfony environment (dev, test)')]
    string $env = 'dev',
    #[AsOption(description: 'Skip loading fixtures')]
    bool $noFixtures = false,
): void {
    io()->title(sprintf('Resetting database (%s)', $env));

    \docker_exec(['php', 'bin/console', 'doctrine:database:drop', '--force', '--if-exists', '--env=' . $env]);
    \docker_exec(['php', 'bin/console', 'doctrine:database:create', '--env=' . $env]);
    migrate($env);

    if (!$noFixtures) {
        fixtures($env);
    }
}

#[AsTask(description: 'Validate Doctrine ORM mapping and database schema sync')]
function validate(
    #[AsOption(description: 'Symfony environment (dev, test)')]
    string $env = 'dev',
): void {
    io()->section(sprintf('Validating Doctrine schema (%s)', $env));

    \docker_exec(['php', 'bin/console', 'doctrine:schema:validate', '--env=' . $env]);
}
