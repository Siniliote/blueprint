<?php

declare(strict_types=1);

namespace agent;

use Castor\Attribute\AsArgument;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\io;
use function Castor\run;

#[AsTask(description: 'Run the Blueprint issue planner on a specific GitHub issue with strict guardrails')]
function plan(
    #[AsArgument(description: 'GitHub issue number to target')]
    int $issue,
    #[AsOption(name: 'dry-run', description: 'Check guardrails without launching a session')]
    bool $dryRun = false,
    #[AsOption(name: 'ignore-local-state', description: 'Ignore local deduplication state (never bypasses GitHub guardrails)')]
    bool $ignoreLocalState = false,
    #[AsOption(description: 'Session launcher (auto, agy, agentapi)')]
    string $launcher = 'auto',
    #[AsOption(description: 'Skill execution mode (auto, interactif, autonome)')]
    string $mode = 'auto',
    #[AsOption(name: 'print', description: 'Run agy in non-interactive print mode (-p)')]
    bool $printMode = false,
    #[AsOption(description: 'Override model identifier for the launcher')]
    ?string $model = null,
    #[AsOption(description: 'Reasoning effort passed to agy (low, medium, high, xhigh, max)')]
    ?string $effort = null,
): int {
    return run_issue_dispatcher(
        automationDir: 'blueprint-issues-swarm-planner',
        issue: $issue,
        dryRun: $dryRun,
        ignoreLocalState: $ignoreLocalState,
        launcher: $launcher,
        mode: $mode,
        printMode: $printMode,
        model: $model,
        effort: $effort,
    );
}

#[AsTask(description: 'Run the Blueprint /swarm issue developer on a specific GitHub issue with strict guardrails')]
function dev(
    #[AsArgument(description: 'GitHub issue number to target')]
    int $issue,
    #[AsOption(name: 'dry-run', description: 'Check guardrails without launching a session')]
    bool $dryRun = false,
    #[AsOption(name: 'ignore-local-state', description: 'Ignore local deduplication state (never bypasses GitHub guardrails)')]
    bool $ignoreLocalState = false,
    #[AsOption(description: 'Session launcher (auto, agy, agentapi)')]
    string $launcher = 'auto',
    #[AsOption(description: 'Skill execution mode (auto, interactif, autonome)')]
    string $mode = 'auto',
    #[AsOption(name: 'print', description: 'Run agy in non-interactive print mode (-p)')]
    bool $printMode = false,
    #[AsOption(description: 'Override model identifier for the launcher')]
    ?string $model = null,
    #[AsOption(description: 'Reasoning effort passed to agy (low, medium, high, xhigh, max)')]
    ?string $effort = null,
): int {
    return run_issue_dispatcher(
        automationDir: 'blueprint-issues-swarm-dev',
        issue: $issue,
        dryRun: $dryRun,
        ignoreLocalState: $ignoreLocalState,
        launcher: $launcher,
        mode: $mode,
        printMode: $printMode,
        model: $model,
        effort: $effort,
    );
}

function run_issue_dispatcher(
    string $automationDir,
    int $issue,
    bool $dryRun,
    bool $ignoreLocalState,
    string $launcher,
    string $mode,
    bool $printMode,
    ?string $model,
    ?string $effort,
): int {
    if ($issue <= 0) {
        io()->error('Issue number must be a positive integer.');

        return 2;
    }

    $repoDir = context()->workingDirectory;
    $scriptPath = sprintf('%s/.agents/automations/%s/dispatch.py', $repoDir, $automationDir);

    if (!is_file($scriptPath)) {
        io()->error(sprintf('Dispatcher script not found at "%s".', $scriptPath));

        return 1;
    }

    $ghBin = resolve_gh_agent_gemini_bin($repoDir);
    if (null === $ghBin) {
        io()->error('GitHub App wrapper "gh-agent-gemini" not found. Refusing to fall back to personal gh.');

        return 1;
    }

    $command = [
        'python3',
        $scriptPath,
        '--issue',
        (string) $issue,
        '--launcher',
        $launcher,
        '--mode',
        $mode,
    ];

    if ($dryRun) {
        $command[] = '--dry-run';
    }
    if ($ignoreLocalState) {
        $command[] = '--ignore-local-state';
    }
    if ($printMode) {
        $command[] = '--print';
    }
    if (null !== $model && '' !== $model) {
        $command[] = '--model';
        $command[] = $model;
    }
    if (null !== $effort && '' !== $effort) {
        $command[] = '--effort';
        $command[] = $effort;
    }

    $env = [
        'BLUEPRINT_REPO_DIR' => $repoDir,
        'GH_AGENT_GEMINI_BIN' => $ghBin,
    ];

    $useTty = !$dryRun
        && !$printMode
        && 'agentapi' !== $launcher
        && \function_exists('stream_isatty')
        && @stream_isatty(\STDIN);

    $process = run(
        $command,
        context: context()
            ->withEnvironment($env)
            ->withTty($useTty)
            ->withAllowFailure(),
    );

    return $process->getExitCode() ?? 1;
}

function resolve_gh_agent_gemini_bin(string $repoDir): ?string
{
    $override = getenv('GH_AGENT_GEMINI_BIN');
    if (\is_string($override) && '' !== $override && is_executable($override)) {
        return $override;
    }

    $home = getenv('HOME');
    if (\is_string($home) && '' !== $home) {
        $installed = $home.'/.gemini/config/sidecars/gh-agent-gemini';
        if (is_executable($installed)) {
            return $installed;
        }
    }

    $repoCopy = $repoDir.'/.agents/automations/gh-agent-gemini';
    if (is_executable($repoCopy)) {
        return $repoCopy;
    }

    return null;
}
