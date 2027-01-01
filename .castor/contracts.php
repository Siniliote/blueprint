<?php

declare(strict_types=1);

namespace contracts;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\io;
use function Castor\run;

#[AsTask(name: 'mock:build', namespace: '', description: 'Build the WireMock provider image (mocks/Dockerfile)')]
function mock_build(): void
{
    io()->section('Building WireMock provider image');

    run(['docker', 'build', '-f', 'mocks/Dockerfile', '-t', 'user-bc-mock:latest', '.']);
}

#[AsTask(name: 'mock:up', namespace: '', description: 'Start the stack in isolated mode with WireMock services')]
function mock_up(
    #[AsOption(description: 'Rebuild mock images before starting')]
    bool $build = false,
): void {
    io()->section('Starting isolated stack with WireMock services');

    $command = [
        ...\mock_compose_args(),
        'up', '--detach', '--wait',
    ];

    if ($build) {
        $command[] = '--build';
    }

    \docker_compose($command);

    $endpoints = \resolve_stack_endpoints();

    io()->definitionList(
        ['Compose project' => $endpoints['project']],
        ['Provider WireMock' => sprintf('http://localhost:%s', $endpoints['provider_mock_port'])],
        ['External BC WireMock' => sprintf('http://localhost:%s', $endpoints['external_bc_mock_port'])],
    );
}

#[AsTask(name: 'mock:down', namespace: '', description: 'Stop and remove the WireMock services')]
function mock_down(): void
{
    io()->section('Stopping WireMock services');

    \docker_compose([
        ...\mock_compose_args(),
        'stop', 'provider-mock', 'external-bc-mock',
    ]);
}

#[AsTask(name: 'pact:consumer', namespace: '', description: 'Run Pact Consumer contract tests and generate build/pacts/ files')]
function pact_consumer(): void
{
    io()->section('Running Pact Consumer contract tests');

    \docker_exec(
        ['vendor/bin/phpunit', '--testsuite=contract-consumer'],
        env: [
            'APP_ENV' => 'test',
            'XDEBUG_MODE' => 'off',
        ],
    );
}

#[AsTask(name: 'pact:provider', namespace: '', description: 'Run Pact Provider verification against the Symfony test HTTP server')]
function pact_provider(): void
{
    io()->section('Preparing test database and running Pact Provider verification');

    $env = ['XDEBUG_MODE' => 'off'];

    \docker_exec(['php', 'bin/console', '-e', 'test', 'doctrine:database:create', '--if-not-exists'], env: $env);
    \docker_exec(['php', 'bin/console', '-e', 'test', 'doctrine:migrations:migrate', '--no-interaction'], env: $env);

    // Start an isolated PHP HTTP server in APP_ENV=test inside the container, run the verifier, and stop it cleanly.
    $script = <<<'SH'
set -euo pipefail
APP_ENV=test XDEBUG_MODE=off php -d variables_order=EGPCS -S 127.0.0.1:8081 -t public >/tmp/pact-provider-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "${SERVER_PID}" 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do
    if curl -fsS http://127.0.0.1:8081/api/users >/dev/null 2>&1; then
        break
    fi
    sleep 0.2
done
PACT_PROVIDER_BASE_URL=http://127.0.0.1:8081 vendor/bin/phpunit --testsuite=contract-provider
SH;

    \docker_exec(['bash', '-c', $script], env: $env);
}

#[AsTask(name: 'pact:publish', namespace: '', description: 'Publish generated Pact files in build/pacts/ to the Pact Broker')]
function pact_publish(): void
{
    io()->section('Publishing Pact contracts to the Pact Broker');

    run(['./scripts/pact-publish.sh'], context: context());
}
