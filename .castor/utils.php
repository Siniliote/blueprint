<?php

declare(strict_types=1);

use Castor\Context;
use Symfony\Component\Process\Process;

use function Castor\capture;
use function Castor\context;
use function Castor\run;
use function Castor\variable;

const WORKTREE_DIR = '.worktrees';
const WORKTREE_ENV_FILE = '.env.worktree';
const WORKTREE_COMPOSE_FILE = 'compose.worktree.yaml';
const WORKTREE_HTTP_BASE_PORT = 8100;
const WORKTREE_HTTPS_BASE_PORT = 8543;
const WORKTREE_PROVIDER_MOCK_BASE_PORT = 9089;
const WORKTREE_EXTERNAL_BC_MOCK_BASE_PORT = 9290;
const WORKTREE_MAX_SLOTS = 200;

function is_git_worktree(?string $dir = null): bool
{
    $dir ??= context()->workingDirectory;

    return is_file($dir . '/.git');
}

function git_common_dir(?string $dir = null): ?string
{
    $dir ??= context()->workingDirectory;

    if (!file_exists($dir . '/.git')) {
        return null;
    }

    $output = trim(capture(
        ['git', '-C', $dir, 'rev-parse', '--path-format=absolute', '--git-common-dir'],
        context: context()->withAllowFailure(),
    ));

    return '' !== $output && is_dir($output) ? $output : null;
}

/**
 * @return array<string, string>
 */
function parse_env_file(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $vars = [];
    $lines = file($path, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES);

    if (false === $lines) {
        return [];
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);

        if ('' === $trimmed || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $trimmed, 2);
        $key = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");

        if ('' !== $key) {
            $vars[$key] = $value;
        }
    }

    return $vars;
}

/**
 * @return list<array{path: string, branch: ?string, head: ?string}>
 */
function list_git_worktrees(?string $dir = null): array
{
    $dir ??= context()->workingDirectory;

    $output = capture(
        ['git', '-C', $dir, 'worktree', 'list', '--porcelain'],
        context: context()->withAllowFailure(),
    );

    if ('' === trim($output)) {
        return [];
    }

    $worktrees = [];
    $current = null;

    foreach (preg_split('/\r?\n/', $output) ?: [] as $line) {
        if ('' === $line) {
            if (null !== $current) {
                $worktrees[] = $current;
                $current = null;
            }
            continue;
        }

        if (str_starts_with($line, 'worktree ')) {
            $current = [
                'path' => substr($line, \strlen('worktree ')),
                'branch' => null,
                'head' => null,
            ];
        } elseif (null !== $current && str_starts_with($line, 'HEAD ')) {
            $current['head'] = substr($line, \strlen('HEAD '));
        } elseif (null !== $current && str_starts_with($line, 'branch ')) {
            $ref = substr($line, \strlen('branch '));
            $current['branch'] = str_starts_with($ref, 'refs/heads/') ? substr($ref, \strlen('refs/heads/')) : $ref;
        }
    }

    if (null !== $current) {
        $worktrees[] = $current;
    }

    return $worktrees;
}

function is_port_available(int $port, string $protocol = 'tcp'): bool
{
    $flags = 'udp' === $protocol ? \STREAM_SERVER_BIND : (\STREAM_SERVER_BIND | \STREAM_SERVER_LISTEN);
    $socket = @stream_socket_server(sprintf('%s://0.0.0.0:%d', $protocol, $port), $errno, $errstr, $flags);

    if (false === $socket) {
        return false;
    }

    fclose($socket);

    return true;
}

/**
 * @return array{ports: array<int, true>, projects: array<string, true>}
 */
function collect_other_worktree_allocations(string $currentDir): array
{
    $realCurrent = realpath($currentDir) ?: $currentDir;
    $ports = [];
    $projects = [];

    foreach (list_git_worktrees($currentDir) as $wt) {
        $wtPath = realpath($wt['path']) ?: $wt['path'];

        if ($wtPath === $realCurrent) {
            continue;
        }

        $env = parse_env_file($wtPath . '/' . WORKTREE_ENV_FILE);

        foreach (['HTTP_PORT', 'HTTPS_PORT', 'HTTP3_PORT', 'PROVIDER_MOCK_PORT', 'EXTERNAL_BC_MOCK_PORT'] as $portKey) {
            if (isset($env[$portKey]) && ctype_digit($env[$portKey])) {
                $ports[(int) $env[$portKey]] = true;
            }
        }

        if (isset($env['COMPOSE_PROJECT_NAME']) && '' !== $env['COMPOSE_PROJECT_NAME']) {
            $projects[$env['COMPOSE_PROJECT_NAME']] = true;
        } elseif (!is_git_worktree($wtPath)) {
            $projects[sanitize_compose_project_name(basename($wtPath))] = true;
        }
    }

    return ['ports' => $ports, 'projects' => $projects];
}

function sanitize_compose_project_name(string $name): string
{
    $sanitized = strtolower((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', $name));
    $sanitized = trim($sanitized, '-_');

    if ('' === $sanitized || !ctype_alnum($sanitized[0])) {
        $sanitized = 'app-' . $sanitized;
    }

    return substr($sanitized, 0, 63);
}

/**
 * @param array<string, true> $usedProjects
 */
function compute_worktree_project_name(string $dir, string $mainRepoDir, array $usedProjects): string
{
    $repoSlug = sanitize_compose_project_name(basename($mainRepoDir));
    $wtSlug = sanitize_compose_project_name(basename($dir));

    $candidate = str_starts_with($wtSlug, $repoSlug . '-')
        ? $wtSlug
        : sanitize_compose_project_name($repoSlug . '-' . $wtSlug);

    if (!isset($usedProjects[$candidate])) {
        return $candidate;
    }

    $hash = substr(sha1(realpath($dir) ?: $dir), 0, 6);

    return sanitize_compose_project_name(substr($candidate, 0, 56) . '-' . $hash);
}

/**
 * @param array<int, true> $usedPorts
 *
 * @return array{http: int, https: int, provider_mock: int, external_bc_mock: int}
 */
function allocate_worktree_ports(array $usedPorts): array
{
    for ($slot = 0; $slot < WORKTREE_MAX_SLOTS; ++$slot) {
        $http = WORKTREE_HTTP_BASE_PORT + $slot;
        $https = WORKTREE_HTTPS_BASE_PORT + $slot;
        $providerMock = WORKTREE_PROVIDER_MOCK_BASE_PORT + $slot;
        $externalBcMock = WORKTREE_EXTERNAL_BC_MOCK_BASE_PORT + $slot;

        if (
            isset($usedPorts[$http])
            || isset($usedPorts[$https])
            || isset($usedPorts[$providerMock])
            || isset($usedPorts[$externalBcMock])
        ) {
            continue;
        }

        if (
            is_port_available($http, 'tcp')
            && is_port_available($https, 'tcp')
            && is_port_available($https, 'udp')
            && is_port_available($providerMock, 'tcp')
            && is_port_available($externalBcMock, 'tcp')
        ) {
            return [
                'http' => $http,
                'https' => $https,
                'provider_mock' => $providerMock,
                'external_bc_mock' => $externalBcMock,
            ];
        }
    }

    throw new \RuntimeException('Could not find available HTTP/HTTPS/WireMock ports for this git worktree.');
}

/**
 * Generates .env.worktree and compose.worktree.yaml when running inside a git worktree.
 *
 * @return array<string, string>
 */
function ensure_worktree_config(?string $dir = null, bool $force = false, bool $tmpfsDb = true): array
{
    $dir ??= context()->workingDirectory;

    if (!is_git_worktree($dir)) {
        return [];
    }

    $envFile = $dir . '/' . WORKTREE_ENV_FILE;
    $composeFile = $dir . '/' . WORKTREE_COMPOSE_FILE;

    if (!$force && is_file($envFile) && is_file($composeFile)) {
        return parse_env_file($envFile);
    }

    $commonDir = git_common_dir($dir);

    if (null === $commonDir) {
        return [];
    }

    $mainRepoDir = dirname($commonDir);
    $allocations = collect_other_worktree_allocations($dir);
    $projectName = compute_worktree_project_name($dir, $mainRepoDir, $allocations['projects']);
    $ports = allocate_worktree_ports($allocations['ports']);

    $env = [
        'COMPOSE_FILE' => 'compose.yaml:compose.override.yaml:' . WORKTREE_COMPOSE_FILE,
        'COMPOSE_PROJECT_NAME' => $projectName,
        'HTTP_PORT' => (string) $ports['http'],
        'HTTPS_PORT' => (string) $ports['https'],
        'HTTP3_PORT' => (string) $ports['https'],
        'PROVIDER_MOCK_PORT' => (string) $ports['provider_mock'],
        'EXTERNAL_BC_MOCK_PORT' => (string) $ports['external_bc_mock'],
    ];

    $envContent = "# Auto-generated for git worktree isolation (ignored by git)\n";
    foreach ($env as $key => $value) {
        $envContent .= sprintf("%s=%s\n", $key, $value);
    }
    file_put_contents($envFile, $envContent);

    $composerCacheVolume = ensure_composer_cache_volume($mainRepoDir);
    $escapedGitDir = str_replace("'", "''", $commonDir);
    $tmpfsDatabaseVolume = $tmpfsDb ? <<<YAML
          database_data:
            driver: local
            driver_opts:
              type: tmpfs
              device: tmpfs
              o: size=512m

        YAML : '';

    $composeContent = <<<YAML
        # Auto-generated for git worktree isolation (ignored by git)
        # Mounts the shared .git directory at the same absolute path so git works inside the container.
        services:
          php:
            environment:
              COMPOSER_CACHE_DIR: /tmp/composer-cache
            volumes:
              - '{$escapedGitDir}:{$escapedGitDir}'
              - composer_cache:/tmp/composer-cache

        volumes:
          composer_cache:
            name: {$composerCacheVolume}
            external: true
        {$tmpfsDatabaseVolume}
        YAML;
    file_put_contents($composeFile, $composeContent);

    // Copy .env.local from the main worktree when present and not yet created locally
    $mainEnvLocal = $mainRepoDir . '/.env.local';
    $wtEnvLocal = $dir . '/.env.local';
    if (is_file($mainEnvLocal) && !file_exists($wtEnvLocal)) {
        copy($mainEnvLocal, $wtEnvLocal);
    }

    return $env;
}

function ensure_composer_cache_volume(string $mainRepoDir): string
{
    $volumeName = sanitize_compose_project_name(basename($mainRepoDir) . '-composer-cache');

    $exists = run(
        ['docker', 'volume', 'inspect', $volumeName],
        context: context()->withAllowFailure()->withQuiet(),
    )->isSuccessful();

    if (!$exists) {
        run(
            ['docker', 'volume', 'create', $volumeName],
            context: context()->withAllowFailure()->withQuiet(),
        );
    }

    return $volumeName;
}

function copy_worktree_vendor_if_matching(string $mainRepoDir, string $targetDir): bool
{
    $sourceVendor = $mainRepoDir . '/api/vendor';
    $targetVendor = $targetDir . '/api/vendor';
    $sourceLock = $mainRepoDir . '/api/composer.lock';
    $targetLock = $targetDir . '/api/composer.lock';

    if (!is_file($sourceVendor . '/autoload.php') || file_exists($targetVendor)) {
        return false;
    }

    if (!is_file($sourceLock) || !is_file($targetLock)) {
        return false;
    }

    if (hash_file('sha256', $sourceLock) !== hash_file('sha256', $targetLock)) {
        return false;
    }

    if (!vendor_matches_composer_lock($sourceVendor, $sourceLock)) {
        return false;
    }

    $process = run(
        ['cp', '-a', '--reflink=auto', $sourceVendor, $targetVendor],
        context: context()->withAllowFailure()->withQuiet(),
    );

    if ($process->isSuccessful()) {
        return true;
    }

    // Fallback when cp does not support --reflink=auto (e.g. BSD/macOS)
    return run(
        ['cp', '-a', $sourceVendor, $targetVendor],
        context: context()->withAllowFailure()->withQuiet(),
    )->isSuccessful();
}

function vendor_matches_composer_lock(string $vendorDir, string $lockFile): bool
{
    $installedFile = $vendorDir . '/composer/installed.json';
    if (!is_file($installedFile) || !is_file($lockFile)) {
        return false;
    }

    $lockRaw = file_get_contents($lockFile);
    $installedRaw = file_get_contents($installedFile);
    if (false === $lockRaw || false === $installedRaw) {
        return false;
    }

    try {
        $lockData = json_decode($lockRaw, true, 512, \JSON_THROW_ON_ERROR);
        $installedData = json_decode($installedRaw, true, 512, \JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        return false;
    }

    if (!\is_array($lockData) || !\is_array($installedData)) {
        return false;
    }

    $installedPackages = $installedData['packages'] ?? $installedData;
    if (!\is_array($installedPackages)) {
        return false;
    }

    $installedVersions = [];
    foreach ($installedPackages as $pkg) {
        if (\is_array($pkg) && \is_string($pkg['name'] ?? null) && \is_string($pkg['version'] ?? null)) {
            $installedVersions[$pkg['name']] = $pkg['version'];
        }
    }

    foreach (['packages', 'packages-dev'] as $section) {
        $lockedPackages = $lockData[$section] ?? [];
        if (!\is_array($lockedPackages)) {
            return false;
        }

        foreach ($lockedPackages as $pkg) {
            if (!\is_array($pkg) || !\is_string($pkg['name'] ?? null) || !\is_string($pkg['version'] ?? null)) {
                return false;
            }

            if (($installedVersions[$pkg['name']] ?? null) !== $pkg['version']) {
                return false;
            }
        }
    }

    return true;
}

/**
 * @return array<string, string>
 */
function worktree_compose_env(?string $dir = null): array
{
    $env = ensure_worktree_config($dir);
    $filtered = [];

    foreach ($env as $key => $value) {
        if (false === getenv($key)) {
            $filtered[$key] = $value;
        }
    }

    return $filtered;
}

/**
 * @return array{project: string, http_port: string, https_port: string, provider_mock_port: string, external_bc_mock_port: string}
 */
function resolve_stack_endpoints(?string $dir = null): array
{
    $dir ??= context()->workingDirectory;
    $wtEnv = is_git_worktree($dir) ? ensure_worktree_config($dir) : [];

    $project = getenv('COMPOSE_PROJECT_NAME') ?: ($wtEnv['COMPOSE_PROJECT_NAME'] ?? sanitize_compose_project_name(basename($dir)));
    $httpPort = getenv('HTTP_PORT') ?: ($wtEnv['HTTP_PORT'] ?? '80');
    $httpsPort = getenv('HTTPS_PORT') ?: ($wtEnv['HTTPS_PORT'] ?? '443');
    $providerMockPort = getenv('PROVIDER_MOCK_PORT') ?: ($wtEnv['PROVIDER_MOCK_PORT'] ?? '8089');
    $externalBcMockPort = getenv('EXTERNAL_BC_MOCK_PORT') ?: ($wtEnv['EXTERNAL_BC_MOCK_PORT'] ?? '8090');

    return [
        'project' => (string) $project,
        'http_port' => (string) $httpPort,
        'https_port' => (string) $httpsPort,
        'provider_mock_port' => (string) $providerMockPort,
        'external_bc_mock_port' => (string) $externalBcMockPort,
    ];
}

/**
 * @return list<string>
 */
function mock_compose_args(?string $dir = null): array
{
    $dir ??= context()->workingDirectory;
    $files = ['compose.yaml', 'compose.override.yaml'];

    if (is_git_worktree($dir)) {
        ensure_worktree_config($dir);
        $files[] = WORKTREE_COMPOSE_FILE;
    }

    $files[] = 'compose.mock.yaml';

    $args = [];
    foreach ($files as $file) {
        $args[] = '-f';
        $args[] = $file;
    }

    $args[] = '--profile';
    $args[] = 'mock';

    return $args;
}

function docker_image_exists(string $image): bool
{
    $process = run(
        ['docker', 'image', 'inspect', $image],
        context: context()->withAllowFailure()->withQuiet(),
    );

    return $process->isSuccessful();
}

/**
 * @param list<string> $subCommand
 */
function docker_compose(array $subCommand, ?Context $c = null): Process
{
    $c ??= context();

    $worktreeEnv = worktree_compose_env($c->workingDirectory);
    if ([] !== $worktreeEnv) {
        $c = $c->withEnvironment($worktreeEnv);
    }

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
