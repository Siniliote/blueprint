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

/**
 * @param list<string> $compareFiles
 */
#[AsTask(description: 'Compute and compare /swarm token metrics from Antigravity transcripts')]
function metrics(
    #[AsOption(description: 'Coordinator conversation ID or transcript path')]
    ?string $coordinator = null,
    #[AsOption(description: 'Comma-separated worker conversation IDs or transcript paths')]
    ?string $conversations = null,
    #[AsOption(description: 'Label for this benchmark report')]
    string $label = 'swarm-session',
    #[AsOption(name: 'git-range', description: 'Git range (e.g. main..HEAD) used to compute delivered LOC')]
    ?string $gitRange = null,
    #[AsOption(name: 'lines-added', description: 'Override delivered lines added')]
    ?int $linesAdded = null,
    #[AsOption(name: 'infection-msi', description: 'Optional Infection MSI percentage')]
    ?float $infectionMsi = null,
    #[AsOption(name: 'output-json', description: 'Path to save the benchmark JSON report')]
    ?string $outputJson = null,
    #[AsOption(description: 'Baseline JSON file to compare against')]
    ?string $compare = null,
    #[AsOption(name: 'compare-files', description: 'Two saved benchmark JSON files to compare (pass twice: baseline then candidate)')]
    array $compareFiles = [],
    #[AsOption(name: 'simulate-baseline', description: 'Run counterfactual projection on a saved baseline JSON')]
    ?string $simulateBaseline = null,
    #[AsOption(description: 'Output format (markdown or json)')]
    string $format = 'markdown',
): int {
    $repoDir = context()->workingDirectory;
    $scriptPath = $repoDir.'/.agents/tools/swarm_metrics.py';

    if (!is_file($scriptPath)) {
        io()->error(sprintf('Metrics script not found at "%s".', $scriptPath));

        return 1;
    }

    $command = ['python3', $scriptPath, '--repo-dir', $repoDir, '--label', $label, '--format', $format];

    if (null !== $coordinator && '' !== $coordinator) {
        $command[] = '--coordinator';
        $command[] = $coordinator;
    }
    if (null !== $conversations && '' !== $conversations) {
        $command[] = '--conversations';
        $command[] = $conversations;
    }
    if (null !== $gitRange && '' !== $gitRange) {
        $command[] = '--git-range';
        $command[] = $gitRange;
    }
    if (null !== $linesAdded) {
        $command[] = '--lines-added';
        $command[] = (string) $linesAdded;
    }
    if (null !== $infectionMsi) {
        $command[] = '--infection-msi';
        $command[] = (string) $infectionMsi;
    }
    if (null !== $outputJson && '' !== $outputJson) {
        $command[] = '--output-json';
        $command[] = $outputJson;
    }
    if (null !== $compare && '' !== $compare) {
        $command[] = '--compare';
        $command[] = $compare;
    }
    if (2 === \count($compareFiles)) {
        $command[] = '--compare-files';
        $command[] = $compareFiles[0];
        $command[] = $compareFiles[1];
    } elseif ([] !== $compareFiles) {
        io()->error('--compare-files must be passed exactly twice (baseline then candidate).');

        return 2;
    }
    if (null !== $simulateBaseline && '' !== $simulateBaseline) {
        $command[] = '--simulate-baseline';
        $command[] = $simulateBaseline;
    }

    $process = run(
        $command,
        context: context()->withAllowFailure(),
    );

    return $process->getExitCode() ?? 1;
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
