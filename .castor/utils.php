<?php

declare(strict_types=1);

use Castor\Context;
use Symfony\Component\Process\Process;

use function Castor\context;
use function Castor\run;
use function Castor\variable;

/**
 * @param list<string> $subCommand
 */
function docker_compose(array $subCommand, ?Context $c = null): Process
{
    $c ??= context();

    return run(['docker', 'compose', ...$subCommand], context: $c);
}

/**
 * @param list<string>          $command
 * @param array<string, string> $env
 */
function docker_exec(array $command, ?string $service = null, array $env = [], ?Context $c = null, ?string $user = null): Process
{
    $c ??= context();
    $service ??= (string) variable('php_service', 'php');

    if (null === $user && \function_exists('posix_geteuid') && \function_exists('posix_getegid')) {
        $user = sprintf('%d:%d', posix_geteuid(), posix_getegid());
    }

    $dockerCommand = ['exec'];

    if (!$c->tty && !$c->pty) {
        $dockerCommand[] = '-T';
    }

    if (null !== $user) {
        $dockerCommand[] = '--user';
        $dockerCommand[] = $user;
    }

    foreach ($env as $key => $value) {
        $dockerCommand[] = '-e';
        $dockerCommand[] = sprintf('%s=%s', $key, $value);
    }

    $dockerCommand[] = $service;

    return docker_compose([...$dockerCommand, ...$command], $c);
}
