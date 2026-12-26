<?php

declare(strict_types=1);

namespace docker;

use Castor\Attribute\AsArgument;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;
use Symfony\Component\Console\Input\InputOption;

use function Castor\context;
use function Castor\io;
use function Castor\variable;

#[AsTask(description: 'Build the Docker images', aliases: ['build'])]
function build(
    #[AsOption(description: 'Do not use cache when building the image')]
    bool $noCache = false,
    #[AsOption(description: 'Always attempt to pull a newer version of the base image', mode: InputOption::VALUE_NEGATABLE)]
    bool $pull = true,
): void {
    io()->section('Building Docker images');

    $command = ['build'];

    if ($pull) {
        $command[] = '--pull';
    }

    if ($noCache) {
        $command[] = '--no-cache';
    }

    \docker_compose($command);
}

#[AsTask(description: 'Start the Docker containers in detached mode', aliases: ['up'])]
function up(
    #[AsOption(description: 'Wait for services to be healthy', mode: InputOption::VALUE_NEGATABLE)]
    bool $wait = true,
): void {
    io()->section('Starting Docker containers');

    $command = ['up', '--detach'];

    if ($wait) {
        $command[] = '--wait';
    }

    \docker_compose($command);

    $endpoints = \resolve_stack_endpoints();
    $httpUrl = '80' === $endpoints['http_port'] ? 'http://localhost' : sprintf('http://localhost:%s', $endpoints['http_port']);
    $httpsUrl = '443' === $endpoints['https_port'] ? 'https://localhost' : sprintf('https://localhost:%s', $endpoints['https_port']);

    io()->definitionList(
        ['Compose project' => $endpoints['project']],
        ['HTTP' => $httpUrl],
        ['HTTPS' => $httpsUrl],
    );
}

#[AsTask(description: 'Stop the Docker containers without removing them', aliases: ['stop'])]
function stop(): void
{
    io()->section('Stopping Docker containers');

    \docker_compose(['stop']);
}

#[AsTask(description: 'Stop and remove the Docker containers', aliases: ['down'])]
function down(
    #[AsOption(description: 'Also remove named volumes declared in compose.yaml')]
    bool $volumes = false,
): void {
    io()->section('Stopping and removing Docker containers');

    $command = ['down', '--remove-orphans'];

    if ($volumes) {
        $command[] = '--volumes';
    }

    \docker_compose($command);
}

#[AsTask(description: 'Show live logs from Docker containers', aliases: ['logs'])]
function logs(
    #[AsArgument(description: 'Optional service name to filter logs')]
    ?string $service = null,
    #[AsOption(description: 'Number of lines to show from the end of the logs')]
    int $tail = 0,
): void {
    $command = ['logs', sprintf('--tail=%d', $tail), '--follow'];

    if (null !== $service) {
        $command[] = $service;
    }

    \docker_compose($command);
}

#[AsTask(description: 'List running Docker containers', aliases: ['ps'])]
function ps(): void
{
    \docker_compose(['ps']);
}

#[AsTask(description: 'Open an interactive bash shell in the FrankenPHP container', aliases: ['bash', 'sh', 'shell'])]
function bash(
    #[AsArgument(description: 'Service name to connect to')]
    ?string $service = null,
    #[AsOption(description: 'Shell binary to execute')]
    string $shell = 'bash',
    #[AsOption(description: 'Connect as root instead of the current host user')]
    bool $root = false,
): void {
    $service ??= (string) variable('php_service', 'php');

    \docker_exec([$shell], service: $service, c: context()->withTty(), user: $root ? 'root' : null);
}
