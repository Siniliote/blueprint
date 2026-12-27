<?php

declare(strict_types=1);

namespace worktree;

use Castor\Attribute\AsArgument;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;
use Symfony\Component\Console\Input\InputOption;

use function Castor\capture;
use function Castor\context;
use function Castor\io;
use function Castor\run;

#[AsTask(description: 'Create an isolated git worktree with its own Docker stack and ports', aliases: ['wt:create'])]
function create(
    #[AsArgument(description: 'Branch name to checkout or create')]
    string $branch,
    #[AsOption(description: 'Custom directory path for the worktree (defaults to .worktrees/<branch>)')]
    ?string $path = null,
    #[AsOption(description: 'Base ref when creating a new branch')]
    ?string $base = null,
    #[AsOption(description: 'Start the Docker stack and prepare the test database', mode: InputOption::VALUE_NEGATABLE)]
    bool $start = true,
    #[AsOption(description: 'Copy vendor/ from the main worktree when composer.lock matches', mode: InputOption::VALUE_NEGATABLE)]
    bool $copyVendor = true,
    #[AsOption(description: 'Store the worktree PostgreSQL volume in RAM (tmpfs)', mode: InputOption::VALUE_NEGATABLE)]
    bool $tmpfsDb = true,
): void {
    $commonDir = \git_common_dir();
    if (null === $commonDir) {
        io()->error('Current directory is not inside a git repository.');

        return;
    }

    $mainRepoDir = dirname($commonDir);
    $slug = \sanitize_compose_project_name($branch);
    $targetPath = $path ?? sprintf('%s/%s/%s', $mainRepoDir, \WORKTREE_DIR, $slug);

    if (file_exists($targetPath)) {
        io()->error(sprintf('Target path "%s" already exists.', $targetPath));

        return;
    }

    $parentDir = dirname($targetPath);
    if (!is_dir($parentDir) && !mkdir($parentDir, 0777, true) && !is_dir($parentDir)) {
        io()->error(sprintf('Failed to create parent directory "%s".', $parentDir));

        return;
    }

    io()->title(sprintf('Creating worktree for branch "%s"', $branch));

    $branchExists = run(
        ['git', 'show-ref', '--verify', '--quiet', 'refs/heads/' . $branch],
        context: context()->withAllowFailure()->withQuiet(),
    )->isSuccessful();

    $gitCommand = ['git', 'worktree', 'add'];
    if ($branchExists) {
        $gitCommand[] = $targetPath;
        $gitCommand[] = $branch;
    } else {
        $gitCommand[] = '-b';
        $gitCommand[] = $branch;
        $gitCommand[] = $targetPath;
        if (null !== $base) {
            $gitCommand[] = $base;
        }
    }

    run($gitCommand);

    $realTargetPath = realpath($targetPath) ?: $targetPath;
    $env = \ensure_worktree_config($realTargetPath, force: true, tmpfsDb: $tmpfsDb);

    if ($copyVendor && \copy_worktree_vendor_if_matching($mainRepoDir, $realTargetPath)) {
        io()->note('Copied vendor/ from main worktree (matching composer.lock).');
    }

    if ($start) {
        $wtContext = context()->withWorkingDirectory($realTargetPath);
        $devImage = (getenv('IMAGES_PREFIX') ?: '') . 'app-php-dev';

        if (!\docker_image_exists($devImage)) {
            io()->section(sprintf('Building dev image "%s" (not found locally)', $devImage));
            \docker_compose(['build', '--pull'], $wtContext);
        }

        io()->section('Starting isolated Docker containers');
        \docker_compose(['up', '--detach', '--wait'], $wtContext);

        io()->section('Preparing test database');
        \docker_exec(['php', 'bin/console', 'doctrine:database:create', '--if-not-exists', '--env=test'], c: $wtContext);
        \docker_exec(['php', 'bin/console', 'doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration', '--env=test'], c: $wtContext);
    }

    io()->success('Worktree ready.');
    io()->definitionList(
        ['Path' => $realTargetPath],
        ['Branch' => $branch],
        ['Compose project' => $env['COMPOSE_PROJECT_NAME'] ?? ''],
        ['HTTP' => sprintf('http://localhost:%s', $env['HTTP_PORT'] ?? '80')],
        ['HTTPS' => sprintf('https://localhost:%s', $env['HTTPS_PORT'] ?? '443')],
        ['Provider WireMock' => sprintf('http://localhost:%s', $env['PROVIDER_MOCK_PORT'] ?? '8089')],
        ['External BC WireMock' => sprintf('http://localhost:%s', $env['EXTERNAL_BC_MOCK_PORT'] ?? '8090')],
    );
}

#[AsTask(description: 'Generate or refresh .env.worktree and compose.worktree.yaml for the current worktree', aliases: ['wt:init'])]
function init(
    #[AsOption(description: 'Regenerate worktree configuration and allocate new ports')]
    bool $force = false,
    #[AsOption(description: 'Store the worktree PostgreSQL volume in RAM (tmpfs)', mode: InputOption::VALUE_NEGATABLE)]
    bool $tmpfsDb = true,
): void {
    if (!\is_git_worktree()) {
        io()->note('Current directory is the main git working tree; no worktree override is needed.');

        return;
    }

    $env = \ensure_worktree_config(force: $force, tmpfsDb: $tmpfsDb);

    io()->success('Worktree Docker configuration is ready.');
    io()->definitionList(
        ['Compose project' => $env['COMPOSE_PROJECT_NAME'] ?? ''],
        ['HTTP' => sprintf('http://localhost:%s', $env['HTTP_PORT'] ?? '80')],
        ['HTTPS' => sprintf('https://localhost:%s', $env['HTTPS_PORT'] ?? '443')],
        ['Provider WireMock' => sprintf('http://localhost:%s', $env['PROVIDER_MOCK_PORT'] ?? '8089')],
        ['External BC WireMock' => sprintf('http://localhost:%s', $env['EXTERNAL_BC_MOCK_PORT'] ?? '8090')],
    );
}

#[AsTask(name: 'list', description: 'List git worktrees with their Docker Compose project, ports and status', aliases: ['wt:list'])]
function list_worktrees(): void
{
    $worktrees = \list_git_worktrees();

    if ([] === $worktrees) {
        io()->warning('No git worktrees found.');

        return;
    }

    $rows = [];
    foreach ($worktrees as $wt) {
        $path = $wt['path'];
        $isWt = \is_git_worktree($path);
        $env = $isWt ? \parse_env_file($path . '/' . \WORKTREE_ENV_FILE) : [];

        $project = $env['COMPOSE_PROJECT_NAME'] ?? \sanitize_compose_project_name(basename($path));
        $httpPort = $env['HTTP_PORT'] ?? ($isWt ? 'auto' : '80');
        $httpsPort = $env['HTTPS_PORT'] ?? ($isWt ? 'auto' : '443');

        $runningCount = trim(capture(
            ['docker', 'ps', '-q', '--filter', 'label=com.docker.compose.project=' . $project],
            context: context()->withAllowFailure(),
        ));
        $status = '' !== $runningCount ? 'running' : 'stopped';

        $rows[] = [
            $path,
            $wt['branch'] ?? '(detached)',
            $project,
            'auto' === $httpPort ? 'auto' : 'http://localhost:' . $httpPort,
            'auto' === $httpsPort ? 'auto' : 'https://localhost:' . $httpsPort,
            $status,
        ];
    }

    io()->table(['Path', 'Branch', 'Compose project', 'HTTP', 'HTTPS', 'Status'], $rows);
}

#[AsTask(description: 'Stop and remove a worktree Docker stack (including volumes) and remove the git worktree', aliases: ['wt:remove', 'wt:rm'])]
function remove(
    #[AsArgument(description: 'Branch name, directory name, Compose project name or path of the worktree to remove')]
    string $target,
    #[AsOption(description: 'Force removal even with uncommitted changes')]
    bool $force = false,
): void {
    $worktrees = \list_git_worktrees();
    $resolvedTarget = realpath($target) ?: $target;
    $matched = null;

    foreach ($worktrees as $wt) {
        $wtPath = realpath($wt['path']) ?: $wt['path'];
        $env = \parse_env_file($wtPath . '/' . \WORKTREE_ENV_FILE);

        if (
            $wtPath === $resolvedTarget
            || basename($wtPath) === $target
            || $wt['branch'] === $target
            || ($env['COMPOSE_PROJECT_NAME'] ?? null) === $target
        ) {
            $matched = $wt;
            break;
        }
    }

    if (null === $matched) {
        io()->error(sprintf('No git worktree matched "%s". Run "castor wt:list" to see available worktrees.', $target));

        return;
    }

    $wtPath = $matched['path'];

    if (!\is_git_worktree($wtPath)) {
        io()->error(sprintf('Refusing to remove the main git working tree ("%s").', $wtPath));

        return;
    }

    io()->title(sprintf('Removing worktree "%s"', $wtPath));

    if (is_file($wtPath . '/' . \WORKTREE_ENV_FILE)) {
        io()->section('Stopping and removing Docker containers and volumes');
        $wtContext = context()->withWorkingDirectory($wtPath)->withAllowFailure();
        \docker_compose(['down', '--volumes', '--remove-orphans'], $wtContext);
    }

    foreach ([\WORKTREE_ENV_FILE, \WORKTREE_COMPOSE_FILE] as $generatedFile) {
        $fullPath = $wtPath . '/' . $generatedFile;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    io()->section('Removing git worktree');
    $gitCommand = ['git', 'worktree', 'remove'];
    if ($force) {
        $gitCommand[] = '--force';
    }
    $gitCommand[] = $wtPath;

    run($gitCommand);

    io()->success(sprintf('Worktree "%s" and its Docker resources have been removed.', $wtPath));
}
