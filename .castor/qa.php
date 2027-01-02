<?php

declare(strict_types=1);

namespace qa;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

use function Castor\capture;
use function Castor\context;
use function Castor\io;
use function Castor\parallel;
use function Castor\run;

const QA_REPORT_DIR = 'build/qa';
const QA_INFECTION_COVERAGE_DIR = QA_REPORT_DIR.'/infection-coverage';
const QA_PCOV_PHP_OPTIONS = '-d pcov.enabled=1 -d pcov.directory=/app/src';
const QA_PARATEST_MIN_PROCESSES = 1;
const QA_PARATEST_MAX_PROCESSES = 32;
const QA_PARATEST_DEFAULT_MAX_PROCESSES = 4;
const QA_PARATEST_DEFAULT_TESTSUITE = 'Project Test Suite';
const QA_PARATEST_PCOV_PASSTHRU_PHP = "'-d' 'pcov.enabled=1' '-d' 'pcov.directory=/app/src'";
const QA_HISTORY_LIMIT = 5;
const QA_MAX_OUTPUT_LENGTH = 100_000;

/** @var list<string> */
const QA_TEST_VALUE_OPTIONS = [
    '-c',
    '-d',
    '-m',
    '--bootstrap',
    '--cache-directory',
    '--configuration',
    '--coverage-clover',
    '--coverage-cobertura',
    '--coverage-crap4j',
    '--coverage-filter',
    '--coverage-html',
    '--coverage-openclover',
    '--coverage-php',
    '--coverage-xml',
    '--default-time-limit',
    '--exclude-filter',
    '--exclude-group',
    '--exclude-testsuite',
    '--filter',
    '--globals-backup',
    '--group',
    '--include-path',
    '--log-junit',
    '--log-teamcity',
    '--max-batch-size',
    '--max-processes',
    '--order-by',
    '--passthru-php',
    '--prepend',
    '--random-order-seed',
    '--random-seed',
    '--repeat',
    '--retry',
    '--runner',
    '--shard-test-distribution',
    '--shard-test-distribution-seed',
    '--static-backup',
    '--testdox-html',
    '--testdox-text',
    '--testsuite',
    '--tmp-dir',
];

/** @var list<string> */
const QA_LINT_LABELS = [
    'lint:container',
    'lint:yaml',
    'lint:twig',
    'openapi:dump',
    'doctrine:schema:validate',
];

/** @var list<string> */
const QA_PHPSTAN_PATHS = [
    'bin/',
    'config/',
    'mate/src/',
    'public/',
    'src/',
    'tests/',
];

/** @var list<string> */
const QA_PHPSTAN_EXCLUDED_PATHS = [
    'config/reference.php',
    'tests/bootstrap.php',
    'tests/object-manager.php',
];

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run tests in the test environment (ParaTest in parallel, PHPUnit for single files or contract suites)', aliases: ['test', 'phpunit'])]
function test(#[AsRawTokens] array $rawTokens = []): int
{
    try {
        $parsed = parse_test_raw_tokens($rawTokens, context()->workingDirectory);
        $resolvedProcesses = $parsed['usePhpunit'] ? null : resolve_paratest_processes($parsed['processes']);
    } catch (\InvalidArgumentException $exception) {
        io()->error($exception->getMessage());

        return 1;
    }

    if ($parsed['usePhpunit']) {
        io()->section('Running PHPUnit tests');
        $command = $parsed['requestsCoverage']
            ? ['php', '-d', 'pcov.enabled=1', '-d', 'pcov.directory=/app/src', 'bin/phpunit', ...$parsed['forwardedArgs']]
            : ['bin/phpunit', ...$parsed['forwardedArgs']];
        \docker_exec($command, env: qa_base_env(['APP_ENV' => 'test']));

        return 0;
    }

    assert(null !== $resolvedProcesses);

    if (!$parsed['noPrepareDb']) {
        $prepareStart = microtime(true);
        $prepareProcess = prepare_test_databases($resolvedProcesses);
        if (!$prepareProcess->isSuccessful()) {
            $exitCode = $prepareProcess->getExitCode() ?? 1;
            $duration = microtime(true) - $prepareStart;
            io()->error(sprintf('Test database preparation failed (exit %d, %.2fs).', $exitCode, $duration));
            $output = sanitize_process_output($prepareProcess);
            if ('' !== $output) {
                io()->writeln($output, OutputInterface::OUTPUT_RAW);
            }

            return 1;
        }
    }

    io()->section(sprintf('Running ParaTest tests (%d processes)', $resolvedProcesses));

    $command = build_paratest_command(
        processes: $resolvedProcesses,
        withCoverage: $parsed['requestsCoverage'],
        extraArgs: $parsed['forwardedArgs'],
        addDefaultTestsuite: !$parsed['hasExplicitTestsuite'] && !$parsed['hasExplicitPath'],
    );

    \docker_exec($command, env: qa_base_env(['APP_ENV' => 'test']));

    return 0;
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run PHPStan static analysis', aliases: ['phpstan'])]
function phpstan(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Running PHPStan');

    \docker_exec(['vendor/bin/phpstan', 'analyse', '--memory-limit=512M', ...$rawTokens], env: qa_base_env());
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Check coding standards with PHP-CS-Fixer (dry-run)', aliases: ['cs', 'cs-check'])]
function cs(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Checking coding standards (PHP-CS-Fixer)');

    \docker_exec(['vendor/bin/php-cs-fixer', 'check', '--diff', ...$rawTokens], env: qa_base_env());
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Fix coding standards with PHP-CS-Fixer', aliases: ['cs-fix'])]
function cs_fix(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Fixing coding standards (PHP-CS-Fixer)');

    \docker_exec(['vendor/bin/php-cs-fixer', 'fix', ...$rawTokens], env: qa_base_env());
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Run Infection mutation testing (supports --diff for --git-diff-lines and forwards Infection options)', aliases: ['infection'])]
function infection(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Running Infection mutation tests');

    ensure_qa_report_dir();

    \docker_exec(
        ['php', '-d', 'memory_limit=512M', 'vendor/bin/infection', ...build_infection_arguments($rawTokens)],
        env: qa_base_env(['APP_ENV' => 'test']),
    );
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Check architecture rules with PHPArkitect', aliases: ['arkitect', 'phparkitect'])]
function arkitect(#[AsRawTokens] array $rawTokens = []): void
{
    io()->section('Running PHPArkitect');

    \docker_exec(['vendor/bin/phparkitect', 'check', ...$rawTokens], env: qa_base_env());
}

#[AsTask(description: 'Run Symfony linters (container, YAML, Twig), OpenAPI dump validation and Doctrine schema validation', aliases: ['lint'])]
function lint(): void
{
    io()->section('Running Symfony linters');

    \docker_exec(['scripts/qa-lint.sh'], env: qa_base_env());
}

#[AsTask(description: 'Run the fast local/AI QA loop (auto-fix CS, PHPStan, PHPArkitect, linters, docs checks, ParaTest without coverage/Pact/Infection)', aliases: ['qa-fast'])]
function fast(
    #[AsOption(name: 'no-fix', description: 'Check coding standards without modifying files')]
    bool $noFix = false,
    #[AsOption(name: 'no-test', description: 'Skip ParaTest execution')]
    bool $noTest = false,
    #[AsOption(name: 'no-docs', description: 'Skip Markdown lint and link checks')]
    bool $noDocs = false,
    #[AsOption(description: 'Quiet on pass with one-line summary and fail-fast output without ANSI codes')]
    bool $compact = false,
    #[AsOption(description: 'Number of ParaTest worker processes (1..32, defaults to PARATEST_PROCESSES or min(nproc, 4))')]
    ?string $processes = null,
): int {
    try {
        $resolvedProcesses = resolve_paratest_processes($processes);
    } catch (\InvalidArgumentException $exception) {
        if ($compact) {
            io()->writeln(sprintf('FAIL qa:fast (%s)', $exception->getMessage()), OutputInterface::OUTPUT_RAW);
        } else {
            io()->error($exception->getMessage());
        }

        return 1;
    }

    if ($compact) {
        return run_fast_compact($noFix, $noTest, $noDocs, $resolvedProcesses);
    }

    io()->title('Running fast QA loop');

    if (!$noFix) {
        try {
            cs_fix();
        } catch (ProcessFailedException) {
            io()->error('PHP-CS-Fixer failed.');

            return 1;
        }
    }

    $warmupStart = microtime(true);
    $warmupProcess = warmup_dev_cache();
    $warmupDuration = microtime(true) - $warmupStart;
    if (!$warmupProcess->isSuccessful()) {
        $exitCode = $warmupProcess->getExitCode() ?? 1;
        $output = sanitize_process_output($warmupProcess);
        io()->error(sprintf('Dev cache warmup failed (exit %d, %.2fs).', $exitCode, $warmupDuration));
        if ('' !== $output) {
            io()->writeln($output, OutputInterface::OUTPUT_RAW);
        }

        return 1;
    }

    io()->section('Running static checks, linters and docs in parallel');
    $parallelResults = run_fast_parallel_checks($noFix, $noDocs, compact: false);

    $failed = [];
    foreach ($parallelResults as $result) {
        io()->writeln(sprintf(
            '  [%s] %s',
            $result['passed'] ? 'PASS' : 'FAIL',
            $result['summary'],
        ));
        if (!$result['passed']) {
            $failed[] = $result;
        }
    }

    if ([] !== $failed) {
        foreach ($failed as $result) {
            io()->section(sprintf('Failed: %s (exit %d)', $result['id'], $result['exitCode']));
            if ('' !== $result['output']) {
                io()->writeln($result['output'], OutputInterface::OUTPUT_RAW);
            }
        }
        io()->error('Fast QA loop failed.');

        return 1;
    }

    if (!$noTest) {
        io()->section(sprintf('Preparing test databases (%d ParaTest processes)', $resolvedProcesses));
        $prepareStart = microtime(true);
        $prepareProcess = prepare_test_databases($resolvedProcesses);
        $prepareDuration = microtime(true) - $prepareStart;
        if (!$prepareProcess->isSuccessful()) {
            $exitCode = $prepareProcess->getExitCode() ?? 1;
            $output = sanitize_process_output($prepareProcess);
            io()->error(sprintf('Test database preparation failed (exit %d, %.2fs).', $exitCode, $prepareDuration));
            if ('' !== $output) {
                io()->writeln($output, OutputInterface::OUTPUT_RAW);
            }

            return 1;
        }

        io()->section(sprintf('Running ParaTest tests (%d processes)', $resolvedProcesses));
        try {
            \docker_exec(
                build_paratest_command(
                    processes: $resolvedProcesses,
                    extraArgs: ['--no-progress', '--colors=never'],
                ),
                env: qa_base_env(['APP_ENV' => 'test']),
            );
        } catch (ProcessFailedException) {
            io()->error('ParaTest tests failed.');

            return 1;
        }
    }

    io()->success('Fast QA loop passed.');

    return 0;
}

#[AsTask(description: 'Run PHP-CS-Fixer, PHPStan and PHPArkitect on modified PHP files (quiet on pass, fail-fast on error)', aliases: ['qa-changed'])]
function changed(
    #[AsOption(description: 'Git base ref to include committed changes since <base>...HEAD')]
    ?string $base = null,
    #[AsOption(name: 'no-fix', description: 'Check coding standards without modifying files')]
    bool $noFix = false,
): int {
    $cwd = context()->workingDirectory;

    $baseSha = null;
    if (null !== $base) {
        $baseSha = resolve_git_commit_sha($cwd, $base);
        if (null === $baseSha) {
            io()->writeln(
                sprintf('FAIL qa:changed (invalid --base ref: %s)', strip_ansi($base)),
                OutputInterface::OUTPUT_RAW,
            );

            return 1;
        }
    }

    try {
        $phpFiles = collect_changed_php_files($cwd, $baseSha);
    } catch (\RuntimeException $exception) {
        io()->writeln(sprintf('FAIL qa:changed (%s)', $exception->getMessage()), OutputInterface::OUTPUT_RAW);

        return 1;
    }

    if ([] === $phpFiles) {
        io()->writeln('SKIP qa:changed (no modified PHP files)', OutputInterface::OUTPUT_RAW);

        return 0;
    }

    $segments = [];
    $env = qa_base_env();
    $fileCount = count($phpFiles);

    $csLabel = $noFix ? 'cs' : 'cs-fix';
    $csCommand = $noFix
        ? ['vendor/bin/php-cs-fixer', 'check', '--diff', '--config=.php-cs-fixer.dist.php', '--path-mode=intersection', '--show-progress=none', '--no-ansi', '--', ...$phpFiles]
        : ['vendor/bin/php-cs-fixer', 'fix', '--config=.php-cs-fixer.dist.php', '--path-mode=intersection', '--show-progress=none', '--no-ansi', '--', ...$phpFiles];

    $csResult = run_compact_step(
        $csLabel,
        $csCommand,
        env: $env,
        summaryFormatter: static function (string $output, float $duration) use ($csLabel, $fileCount): string {
            $checkedCount = parse_cs_checked_file_count($output) ?? $fileCount;

            return sprintf('%s %s (%.1fs)', $csLabel, format_file_count($checkedCount), $duration);
        },
    );
    if (!$csResult['passed']) {
        return emit_compact_failure($csResult);
    }
    $segments[] = $csResult['summary'];

    $phpstanFiles = filter_phpstan_files($phpFiles);
    if ([] === $phpstanFiles) {
        $segments[] = 'phpstan skipped (0 files in scope)';
    } else {
        $phpstanCount = count($phpstanFiles);
        $phpstanResult = run_compact_step(
            'phpstan',
            ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=512M', '--error-format=raw', '--no-ansi', '--', ...$phpstanFiles],
            env: $env,
            summaryFormatter: static fn (string $output, float $duration): string => sprintf('phpstan %s (%.1fs)', format_file_count($phpstanCount), $duration),
        );
        if (!$phpstanResult['passed']) {
            return emit_compact_failure($phpstanResult);
        }
        $segments[] = $phpstanResult['summary'];
    }

    if (should_run_arkitect_on_changed_files($phpFiles)) {
        $arkitectResult = run_compact_step(
            'arkitect',
            ['vendor/bin/phparkitect', 'check', '--no-ansi'],
            env: $env,
        );
        if (!$arkitectResult['passed']) {
            return emit_compact_failure($arkitectResult);
        }
        $segments[] = $arkitectResult['summary'];
    }

    io()->writeln(format_compact_summary($segments), OutputInterface::OUTPUT_RAW);

    return 0;
}

#[AsTask(description: 'Run the full CI QA suite (CS, PHPStan, PHPArkitect, linters, docs, ParaTest + coverage, Pact, Infection) and generate the QA report', aliases: ['qa', 'qa-ci'])]
function all(
    #[AsOption(name: 'no-coverage', description: 'Skip PHPUnit HTML and Clover coverage reports')]
    bool $noCoverage = false,
    #[AsOption(name: 'no-infection', description: 'Skip Infection mutation testing')]
    bool $noInfection = false,
    #[AsOption(name: 'no-pact', description: 'Skip Pact consumer and provider contract tests')]
    bool $noPact = false,
    #[AsOption(name: 'no-docs', description: 'Skip documentation checks (Markdown lint, internal links, MkDocs build)')]
    bool $noDocs = false,
    #[AsOption(description: 'Number of ParaTest worker processes (1..32, defaults to PARATEST_PROCESSES or min(nproc, 4))')]
    ?string $processes = null,
): int {
    try {
        $resolvedProcesses = resolve_paratest_processes($processes);
    } catch (\InvalidArgumentException $exception) {
        io()->error($exception->getMessage());

        return 1;
    }

    $coverage = !$noCoverage;
    $infection = !$noInfection;
    $pact = !$noPact;
    $docs = !$noDocs;

    io()->title('Running QA suite');

    $qaDir = QA_REPORT_DIR;
    ensure_qa_report_dir();
    $suiteStart = microtime(true);

    $warmupProcess = warmup_dev_cache();
    if (!$warmupProcess->isSuccessful()) {
        io()->warning(sprintf(
            'Dev cache warmup failed (exit %d); continuing QA suite.',
            $warmupProcess->getExitCode() ?? 1,
        ));
        $warmupOutput = sanitize_process_output($warmupProcess);
        if ('' !== $warmupOutput) {
            io()->writeln($warmupOutput, OutputInterface::OUTPUT_RAW);
        }
    }

    // 1-5. Static analysis, linters and documentation checks in parallel
    io()->section('Running static analysis, linters and documentation checks in parallel');

    $cwd = context()->workingDirectory;
    if ($docs) {
        \docs\ensure_build_dir($cwd);
    }

    $taskKeys = ['cs', 'phpstan', 'arkitect', 'lint'];
    $callbacks = [
        static fn (): array => run_qa_tool(
            id: 'cs',
            name: 'PHP-CS-Fixer',
            command: ['vendor/bin/php-cs-fixer', 'check', '--diff'],
            quiet: true,
        ),
        static fn (): array => run_qa_tool(
            id: 'phpstan',
            name: 'PHPStan',
            command: ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=512M'],
            quiet: true,
        ),
        static fn (): array => run_qa_tool(
            id: 'arkitect',
            name: 'PHPArkitect',
            command: ['vendor/bin/phparkitect', 'check'],
            quiet: true,
        ),
        static fn (): array => run_qa_linters(),
    ];

    if ($docs) {
        $docsCommands = [
            'docs:lint' => \docs\markdownlint_command($cwd),
            'docs:links' => \docs\lychee_command($cwd),
            'docs:build' => \docs\mkdocs_build_command($cwd),
        ];
        foreach ($docsCommands as $label => $command) {
            $taskKeys[] = $label;
            $callbacks[] = static fn (): array => run_docs_command_silent($label, $command);
        }
    }

    $parallelRawResults = parallel(...$callbacks);
    /** @var array<string, array<string, mixed>> $parallelByKey */
    $parallelByKey = [];
    foreach ($taskKeys as $index => $key) {
        $parallelByKey[$key] = $parallelRawResults[$index];
    }

    if ($docs) {
        /** @var list<array{label: string, exitCode: int, output: string, start: float, end: float}> $docsSubResults */
        $docsSubResults = [
            $parallelByKey['docs:lint'],
            $parallelByKey['docs:links'],
            $parallelByKey['docs:build'],
        ];
        $docsDuration = round(
            max(array_column($docsSubResults, 'end')) - min(array_column($docsSubResults, 'start')),
            2,
        );
        $docsTool = build_qa_docs_tool_result($docsSubResults, $docsDuration);
    } else {
        $docsTool = skipped_qa_tool('docs', 'Documentation', 'Skipped (--no-docs)');
    }

    $tools = [
        $parallelByKey['cs'],
        $parallelByKey['phpstan'],
        $parallelByKey['arkitect'],
        $parallelByKey['lint'],
        $docsTool,
    ];

    foreach ($tools as $tool) {
        $statusLabel = strtoupper((string) $tool['status']);
        $durationLabel = 'skipped' === $tool['status'] ? '-' : sprintf('%.2fs', (float) $tool['durationSeconds']);
        io()->writeln(sprintf('  [%s] %s (%s) - %s', $statusLabel, (string) $tool['name'], $durationLabel, (string) $tool['summary']));
    }
    foreach ($tools as $tool) {
        if ('failed' === $tool['status'] && '' !== $tool['output']) {
            io()->section(sprintf('%s output (exit %d)', (string) $tool['name'], (int) $tool['exitCode']));
            io()->writeln((string) $tool['output'], OutputInterface::OUTPUT_RAW);
        }
    }

    // 6. ParaTest (+ optional PCOV coverage shared with Infection)
    io()->section($coverage
        ? sprintf('Running ParaTest tests with coverage (%d processes)', $resolvedProcesses)
        : sprintf('Running ParaTest tests (%d processes)', $resolvedProcesses));
    \docker_exec(
        ['rm', '-f', QA_REPORT_DIR.'/junit.xml'],
        c: context()->withTty(false)->withPty(false)->withQuiet(),
    );
    $prepareStart = microtime(true);
    $prepareProcess = prepare_test_databases($resolvedProcesses);
    if (!$prepareProcess->isSuccessful()) {
        $prepareDuration = round(microtime(true) - $prepareStart, 2);
        $prepareExitCode = $prepareProcess->getExitCode() ?? 1;
        $phpunitResult = [
            'id' => 'phpunit',
            'name' => $coverage ? 'PHPUnit & Coverage' : 'PHPUnit',
            'status' => 'failed',
            'exitCode' => $prepareExitCode,
            'durationSeconds' => $prepareDuration,
            'summary' => sprintf('Test database preparation failed (exit code %d)', $prepareExitCode),
            'metrics' => [],
            'output' => sanitize_process_output($prepareProcess),
        ];
    } else {
        if ($coverage) {
            reset_infection_coverage_dir();
            $phpunitCommand = build_paratest_command(
                processes: $resolvedProcesses,
                withCoverage: true,
                extraArgs: [
                    '--log-junit', QA_REPORT_DIR.'/junit.xml',
                    '--coverage-html', QA_REPORT_DIR.'/coverage',
                    '--coverage-clover', QA_REPORT_DIR.'/clover.xml',
                    '--coverage-xml', QA_INFECTION_COVERAGE_DIR.'/coverage-xml',
                    '--exclude-source-from-xml-coverage',
                ],
            );
        } else {
            $phpunitCommand = build_paratest_command(
                processes: $resolvedProcesses,
                extraArgs: [
                    '--log-junit', QA_REPORT_DIR.'/junit.xml',
                ],
            );
        }
        $phpunitResult = run_qa_tool(
            id: 'phpunit',
            name: $coverage ? 'PHPUnit & Coverage' : 'PHPUnit',
            command: $phpunitCommand,
            env: ['APP_ENV' => 'test'],
        );
        if ($coverage && container_file_exists($qaDir.'/junit.xml')) {
            \docker_exec(
                ['cp', $qaDir.'/junit.xml', QA_INFECTION_COVERAGE_DIR.'/junit.xml'],
                c: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
            );
        }
        $phpunitMetrics = parse_phpunit_junit(container_read_file($qaDir.'/junit.xml'));
        if ($coverage) {
            $phpunitMetrics = array_merge($phpunitMetrics, parse_clover_coverage(container_read_file($qaDir.'/clover.xml')));
        }
        $phpunitResult['metrics'] = $phpunitMetrics;
        $phpunitResult['summary'] = format_phpunit_summary($phpunitMetrics, $phpunitResult['status']);
    }
    $tools[] = $phpunitResult;

    // 7. Pact contract testing (Consumer + Provider)
    if ($pact) {
        io()->section('Running Pact Consumer contract tests');
        $pactConsumerResult = run_qa_tool(
            id: 'pact-consumer',
            name: 'Pact Consumer',
            command: ['vendor/bin/phpunit', '--testsuite=contract-consumer', '--log-junit', QA_REPORT_DIR.'/pact-consumer-junit.xml'],
            env: ['APP_ENV' => 'test'],
        );
        $pactConsumerMetrics = parse_phpunit_junit(container_read_file($qaDir.'/pact-consumer-junit.xml'));
        $pactConsumerResult['metrics'] = $pactConsumerMetrics;
        $pactConsumerResult['summary'] = format_phpunit_summary($pactConsumerMetrics, $pactConsumerResult['status']);
        $tools[] = $pactConsumerResult;

        io()->section('Running Pact Provider verification');
        $pactProviderScript = <<<'SH'
set -euo pipefail
php bin/console -e test doctrine:database:create --if-not-exists >/dev/null
php bin/console -e test doctrine:migrations:migrate --no-interaction >/dev/null
APP_ENV=test XDEBUG_MODE=off php -d variables_order=EGPCS -S 127.0.0.1:8081 -t public >/tmp/pact-provider-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "${SERVER_PID}" 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do
    if curl -fsS http://127.0.0.1:8081/api/users >/dev/null 2>&1; then
        break
    fi
    sleep 0.2
done
PACT_PROVIDER_BASE_URL=http://127.0.0.1:8081 vendor/bin/phpunit --testsuite=contract-provider --log-junit build/qa/pact-provider-junit.xml
SH;
        $pactProviderResult = run_qa_tool(
            id: 'pact-provider',
            name: 'Pact Provider',
            command: ['bash', '-c', $pactProviderScript],
        );
        $pactProviderMetrics = parse_phpunit_junit(container_read_file($qaDir.'/pact-provider-junit.xml'));
        $pactProviderResult['metrics'] = $pactProviderMetrics;
        $pactProviderResult['summary'] = format_phpunit_summary($pactProviderMetrics, $pactProviderResult['status']);
        $tools[] = $pactProviderResult;
    } else {
        $tools[] = skipped_qa_tool('pact-consumer', 'Pact Consumer', 'Skipped (--no-pact)');
        $tools[] = skipped_qa_tool('pact-provider', 'Pact Provider', 'Skipped (--no-pact)');
    }

    // 8. Infection mutation testing
    if ($infection) {
        io()->section('Running Infection mutation tests');
        $infectionCommand = [
            'php',
            '-d', 'memory_limit=512M',
            'vendor/bin/infection',
            '--no-interaction',
            '--threads=max',
            '--min-msi=85',
            '--min-covered-msi=90',
        ];
        if ($coverage) {
            $infectionCommand[] = '--coverage='.QA_INFECTION_COVERAGE_DIR;
            if ('passed' === $phpunitResult['status']) {
                $infectionCommand[] = '--skip-initial-tests';
            }
        } else {
            // Ignore any leftover build/qa/infection-coverage directory when --no-coverage is requested.
            $infectionCommand[] = '--initial-tests-php-options='.QA_PCOV_PHP_OPTIONS;
        }
        $infectionResult = run_qa_tool(
            id: 'infection',
            name: 'Infection',
            command: $infectionCommand,
            env: ['APP_ENV' => 'test'],
        );
        $infectionMetrics = parse_infection_summary(container_read_file($qaDir.'/infection-summary.json'));
        $infectionResult['metrics'] = $infectionMetrics;
        $infectionResult['summary'] = format_infection_summary($infectionMetrics, $infectionResult['status']);
        $tools[] = $infectionResult;
    } else {
        $tools[] = skipped_qa_tool('infection', 'Infection', 'Skipped (--no-infection)');
    }

    $passedCount = count(array_filter($tools, static fn (array $tool): bool => 'passed' === $tool['status']));
    $failedCount = count(array_filter($tools, static fn (array $tool): bool => 'failed' === $tool['status']));
    $skippedCount = count(array_filter($tools, static fn (array $tool): bool => 'skipped' === $tool['status']));
    $overallStatus = 0 === $failedCount ? 'passed' : 'failed';

    $report = [
        'id' => date('Ymd-His').'-'.bin2hex(random_bytes(3)),
        'generatedAt' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        'status' => $overallStatus,
        'durationSeconds' => round(microtime(true) - $suiteStart, 2),
        'git' => resolve_git_metadata(),
        'summary' => [
            'total' => count($tools),
            'passed' => $passedCount,
            'failed' => $failedCount,
            'skipped' => $skippedCount,
        ],
        'artifacts' => [
            'coverage' => $coverage && container_file_exists($qaDir.'/coverage/index.html'),
            'infection' => $infection && container_file_exists($qaDir.'/infection.html'),
            'docs' => $docs && is_file(context()->workingDirectory.'/'.\docs\DOCS_BUILD_DIR.'/index.html'),
        ],
        'tools' => $tools,
    ];

    write_qa_reports($qaDir, $report);
    render_qa_summary($report);

    return 0 === $failedCount ? 0 : 1;
}

function detect_cpu_count(): int
{
    $nproc = trim(capture(
        ['nproc'],
        context: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    ));
    if (1 === preg_match('/^[1-9][0-9]*$/', $nproc)) {
        return (int) $nproc;
    }

    if (is_readable('/proc/cpuinfo')) {
        $cpuInfo = file_get_contents('/proc/cpuinfo');
        if (false !== $cpuInfo) {
            $count = preg_match_all('/^processor\s*:/m', $cpuInfo);
            if ($count > 0) {
                return $count;
            }
        }
    }

    return 1;
}

function parse_paratest_processes_value(string $raw, string $source): int
{
    if (1 !== preg_match('/^[1-9][0-9]?$/', $raw)) {
        throw new \InvalidArgumentException(sprintf(
            'Invalid %s value "%s" (expected integer between %d and %d).',
            $source,
            strip_ansi($raw),
            QA_PARATEST_MIN_PROCESSES,
            QA_PARATEST_MAX_PROCESSES,
        ));
    }

    $value = (int) $raw;
    if ($value < QA_PARATEST_MIN_PROCESSES || $value > QA_PARATEST_MAX_PROCESSES) {
        throw new \InvalidArgumentException(sprintf(
            'Invalid %s value %d (expected integer between %d and %d).',
            $source,
            $value,
            QA_PARATEST_MIN_PROCESSES,
            QA_PARATEST_MAX_PROCESSES,
        ));
    }

    return $value;
}

function resolve_paratest_processes(int|string|null $processes = null): int
{
    if (\is_string($processes)) {
        return parse_paratest_processes_value($processes, '--processes');
    }

    if (null !== $processes) {
        if ($processes < QA_PARATEST_MIN_PROCESSES || $processes > QA_PARATEST_MAX_PROCESSES) {
            throw new \InvalidArgumentException(sprintf(
                'Invalid --processes value %d (expected integer between %d and %d).',
                $processes,
                QA_PARATEST_MIN_PROCESSES,
                QA_PARATEST_MAX_PROCESSES,
            ));
        }

        return $processes;
    }

    $envValue = getenv('PARATEST_PROCESSES');
    if (false !== $envValue && '' !== $envValue) {
        return parse_paratest_processes_value($envValue, 'PARATEST_PROCESSES');
    }

    return min(detect_cpu_count(), QA_PARATEST_DEFAULT_MAX_PROCESSES);
}

function prepare_test_databases(int $processes, bool $noWarmup = false, bool $skipMigrate = false): Process
{
    $command = ['scripts/prepare-test-databases.sh', sprintf('--processes=%d', $processes)];
    if ($skipMigrate) {
        $command[] = '--skip-migrate';
    }
    if ($noWarmup) {
        $command[] = '--no-warmup';
    }

    return \docker_exec(
        $command,
        env: qa_base_env(),
        c: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );
}

function testsuite_spec_targets_contract(string $value): bool
{
    foreach (explode(',', $value) as $suite) {
        if (str_starts_with(trim($suite), 'contract-')) {
            return true;
        }
    }

    return false;
}

function is_existing_project_file(string $workingDirectory, string $path): bool
{
    if ('' === $path) {
        return false;
    }

    $candidate = str_starts_with($path, '/') ? $path : $workingDirectory.'/'.$path;

    return is_file($candidate);
}

/**
 * @param list<string> $args
 */
function has_cli_option(array $args, string $optionName): bool
{
    foreach ($args as $token) {
        if ('--' === $token) {
            break;
        }
        if ($optionName === $token || str_starts_with($token, $optionName.'=')) {
            return true;
        }
    }

    return false;
}

/**
 * @param list<string> $args
 */
function has_coverage_option(array $args): bool
{
    $hasCoverage = false;
    foreach ($args as $token) {
        if ('--' === $token) {
            break;
        }
        if ('--no-coverage' === $token) {
            return false;
        }
        if (
            str_starts_with($token, '--coverage-')
            && '--coverage-filter' !== $token
            && !str_starts_with($token, '--coverage-filter=')
        ) {
            $hasCoverage = true;
        }
    }

    return $hasCoverage;
}

/**
 * @param list<string> $extraArgs
 *
 * @return list<string>
 */
function build_paratest_command(
    int $processes,
    bool $withCoverage = false,
    array $extraArgs = [],
    bool $addDefaultTestsuite = true,
): array {
    $command = $withCoverage
        ? ['php', '-d', 'pcov.enabled=1', '-d', 'pcov.directory=/app/src', 'vendor/bin/paratest']
        : ['vendor/bin/paratest'];

    $command[] = sprintf('--processes=%d', $processes);

    if ($addDefaultTestsuite) {
        $command[] = '--testsuite='.QA_PARATEST_DEFAULT_TESTSUITE;
    }

    if ($withCoverage && !has_cli_option($extraArgs, '--passthru-php')) {
        $command[] = '--passthru-php='.QA_PARATEST_PCOV_PASSTHRU_PHP;
    }

    return [...$command, ...$extraArgs];
}

/**
 * Parses raw Castor tokens passed to `castor test` to decide between direct PHPUnit
 * execution (single PHP file or contract test suites) and parallel ParaTest execution.
 *
 * @param list<string> $rawTokens
 *
 * @return array{
 *     usePhpunit: bool,
 *     processes: ?int,
 *     noPrepareDb: bool,
 *     hasExplicitTestsuite: bool,
 *     hasExplicitPath: bool,
 *     requestsCoverage: bool,
 *     forwardedArgs: list<string>,
 * }
 */
function parse_test_raw_tokens(array $rawTokens, string $workingDirectory): array
{
    $processes = null;
    $noPrepareDb = false;
    $hasExplicitTestsuite = false;
    $targetsContractSuite = false;
    $positionalPaths = [];
    $targetsFile = false;
    $forwardedArgs = [];
    $afterEndOfOptions = false;

    $count = count($rawTokens);
    for ($i = 0; $i < $count; ++$i) {
        $token = $rawTokens[$i];

        if ($afterEndOfOptions) {
            $forwardedArgs[] = $token;
            $positionalPaths[] = $token;
            if (is_existing_project_file($workingDirectory, $token)) {
                $targetsFile = true;
            }
            continue;
        }

        if ('--' === $token) {
            $afterEndOfOptions = true;
            $forwardedArgs[] = $token;
            continue;
        }

        if ('--no-prepare-db' === $token) {
            $noPrepareDb = true;
            continue;
        }

        if ('--processes' === $token || '-p' === $token) {
            if ($i + 1 >= $count) {
                throw new \InvalidArgumentException(sprintf(
                    'Option %s requires an integer value between %d and %d.',
                    $token,
                    QA_PARATEST_MIN_PROCESSES,
                    QA_PARATEST_MAX_PROCESSES,
                ));
            }
            $processes = parse_paratest_processes_value($rawTokens[++$i], $token);
            continue;
        }

        if (str_starts_with($token, '--processes=')) {
            $processes = parse_paratest_processes_value(substr($token, \strlen('--processes=')), '--processes');
            continue;
        }

        if (str_starts_with($token, '-p=')) {
            $processes = parse_paratest_processes_value(substr($token, \strlen('-p=')), '-p');
            continue;
        }

        if (str_starts_with($token, '-p') && \strlen($token) > 2 && !str_starts_with($token, '--')) {
            $processes = parse_paratest_processes_value(substr($token, 2), '-p');
            continue;
        }

        if ('--testsuite' === $token) {
            $hasExplicitTestsuite = true;
            $forwardedArgs[] = $token;
            if ($i + 1 < $count) {
                $suiteValue = $rawTokens[++$i];
                $forwardedArgs[] = $suiteValue;
                if (testsuite_spec_targets_contract($suiteValue)) {
                    $targetsContractSuite = true;
                }
            }
            continue;
        }

        if (str_starts_with($token, '--testsuite=')) {
            $hasExplicitTestsuite = true;
            $suiteValue = substr($token, \strlen('--testsuite='));
            if (testsuite_spec_targets_contract($suiteValue)) {
                $targetsContractSuite = true;
            }
            $forwardedArgs[] = $token;
            continue;
        }

        if (\in_array($token, QA_TEST_VALUE_OPTIONS, true)) {
            $forwardedArgs[] = $token;
            if ($i + 1 < $count) {
                $forwardedArgs[] = $rawTokens[++$i];
            }
            continue;
        }

        if (str_starts_with($token, '-')) {
            $forwardedArgs[] = $token;
            continue;
        }

        $forwardedArgs[] = $token;
        $positionalPaths[] = $token;
        if (is_existing_project_file($workingDirectory, $token)) {
            $targetsFile = true;
        }
    }

    $usePhpunit = $targetsContractSuite || $targetsFile || count($positionalPaths) > 1;

    return [
        'usePhpunit' => $usePhpunit,
        'processes' => $processes,
        'noPrepareDb' => $noPrepareDb,
        'hasExplicitTestsuite' => $hasExplicitTestsuite,
        'hasExplicitPath' => [] !== $positionalPaths,
        'requestsCoverage' => has_coverage_option($forwardedArgs),
        'forwardedArgs' => $forwardedArgs,
    ];
}

function warmup_dev_cache(): Process
{
    return \docker_exec(
        ['php', 'bin/console', 'cache:warmup'],
        env: qa_base_env(),
        c: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );
}

function ensure_qa_report_dir(): void
{
    \docker_exec(
        ['mkdir', '-p', QA_REPORT_DIR],
        c: context()->withTty(false)->withPty(false)->withQuiet(),
    );
}

function reset_infection_coverage_dir(): void
{
    $quietContext = context()->withTty(false)->withPty(false)->withQuiet();

    \docker_exec(['rm', '-rf', QA_INFECTION_COVERAGE_DIR], c: $quietContext);
    \docker_exec(['mkdir', '-p', QA_INFECTION_COVERAGE_DIR], c: $quietContext);
}

/**
 * Builds Infection CLI arguments from raw Castor tokens.
 * Translates `--diff` into `--git-diff-lines` and injects PCOV options for initial tests
 * unless `--coverage` or `--initial-tests-php-options` is already provided.
 *
 * @param list<string> $rawTokens
 *
 * @return list<string>
 */
function build_infection_arguments(array $rawTokens): array
{
    $args = [];
    $hasCoverage = false;
    $hasInitialTestsPhpOptions = false;
    $hasGitDiffLines = false;
    $translateDiff = false;
    $afterEndOfOptions = false;

    foreach ($rawTokens as $token) {
        if ($afterEndOfOptions) {
            $args[] = $token;
            continue;
        }

        if ('--' === $token) {
            $afterEndOfOptions = true;
            $args[] = $token;
            continue;
        }

        if ('--diff' === $token) {
            $translateDiff = true;
            continue;
        }

        if ('--git-diff-lines' === $token) {
            $hasGitDiffLines = true;
        }

        if ('--coverage' === $token || str_starts_with($token, '--coverage=')) {
            $hasCoverage = true;
        }

        if ('--initial-tests-php-options' === $token || str_starts_with($token, '--initial-tests-php-options=')) {
            $hasInitialTestsPhpOptions = true;
        }

        $args[] = $token;
    }

    if ($translateDiff && !$hasGitDiffLines) {
        array_unshift($args, '--git-diff-lines');
    }

    if (!$hasCoverage && !$hasInitialTestsPhpOptions) {
        array_unshift($args, '--initial-tests-php-options='.QA_PCOV_PHP_OPTIONS);
    }

    return $args;
}

function container_file_exists(string $relativePath): bool
{
    $process = \docker_exec(
        ['test', '-f', $relativePath],
        c: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );

    return $process->isSuccessful();
}

function container_read_file(string $relativePath): ?string
{
    $process = \docker_exec(
        ['cat', $relativePath],
        c: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );

    return $process->isSuccessful() ? $process->getOutput() : null;
}

function container_write_file(string $relativePath, string $content): void
{
    \docker_exec(
        ['php', '-r', 'file_put_contents($argv[1], stream_get_contents(STDIN));', $relativePath],
        env: qa_base_env(),
        c: context()->withInput($content)->withTty(false)->withPty(false)->withQuiet(),
    );
}

/**
 * @param list<string>          $command
 * @param array<string, string> $env
 *
 * @return array{
 *     id: string,
 *     name: string,
 *     status: string,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     metrics: array<string, int|float|string>,
 *     output: string,
 * }
 */
function run_qa_tool(string $id, string $name, array $command, array $env = [], bool $quiet = false): array
{
    $start = microtime(true);
    $execContext = context()->withAllowFailure()->withTty(false)->withPty(false);
    if ($quiet) {
        $execContext = $execContext->withQuiet();
    }
    $process = \docker_exec(
        $command,
        env: qa_base_env($env),
        c: $execContext,
    );
    $duration = round(microtime(true) - $start, 2);
    $exitCode = $process->getExitCode() ?? 1;
    $status = 0 === $exitCode ? 'passed' : 'failed';

    return [
        'id' => $id,
        'name' => $name,
        'status' => $status,
        'exitCode' => $exitCode,
        'durationSeconds' => $duration,
        'summary' => 0 === $exitCode ? 'Passed' : sprintf('Failed (exit code %d)', $exitCode),
        'metrics' => [],
        'output' => sanitize_process_output($process),
    ];
}

/**
 * @return array{
 *     id: string,
 *     name: string,
 *     status: string,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     metrics: array<string, int|float|string>,
 *     output: string,
 * }
 */
function skipped_qa_tool(string $id, string $name, string $reason): array
{
    return [
        'id' => $id,
        'name' => $name,
        'status' => 'skipped',
        'exitCode' => 0,
        'durationSeconds' => 0.0,
        'summary' => $reason,
        'metrics' => [],
        'output' => '',
    ];
}

/**
 * Parses `=== <label> (exit <code>) ===` headers produced by scripts/qa-lint.sh.
 *
 * @return array{
 *     passed: int,
 *     total: int,
 *     sections: array<string, int>,
 *     unknownLabels: list<string>,
 *     duplicateLabels: list<string>,
 *     isValid: bool,
 * }
 */
function parse_qa_lint_output(string $output): array
{
    $sections = [];
    $unknownLabels = [];
    $duplicateLabels = [];

    if (false !== preg_match_all('/^=== ([a-z0-9:_-]+) \(exit (-?\d+)\) ===$/m', $output, $matches, \PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $label = $match[1];
            $code = (int) $match[2];
            if (!\in_array($label, QA_LINT_LABELS, true)) {
                $unknownLabels[] = $label;
                continue;
            }

            if (isset($sections[$label])) {
                $duplicateLabels[] = $label;
                if (0 !== $code) {
                    $sections[$label] = $code;
                }
                continue;
            }

            $sections[$label] = $code;
        }
    }

    $passed = 0;
    foreach (QA_LINT_LABELS as $label) {
        if (isset($sections[$label]) && 0 === $sections[$label]) {
            ++$passed;
        }
    }

    $total = count(QA_LINT_LABELS);

    return [
        'passed' => $passed,
        'total' => $total,
        'sections' => $sections,
        'unknownLabels' => $unknownLabels,
        'duplicateLabels' => $duplicateLabels,
        'isValid' => count($sections) === $total && [] === $unknownLabels && [] === $duplicateLabels,
    ];
}

/**
 * @return array{
 *     id: string,
 *     name: string,
 *     status: string,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     metrics: array<string, int|float|string>,
 *     output: string,
 * }
 */
function run_qa_linters(): array
{
    $start = microtime(true);
    $process = \docker_exec(
        ['scripts/qa-lint.sh'],
        env: qa_base_env(),
        c: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );

    $duration = round(microtime(true) - $start, 2);
    $exitCode = $process->getExitCode() ?? 1;
    $fullOutput = raw_sanitized_process_output($process);
    $parsed = parse_qa_lint_output($fullOutput);
    $allPassed = 0 === $exitCode && $parsed['isValid'] && $parsed['passed'] === $parsed['total'];
    $normalizedExitCode = $allPassed ? 0 : (0 !== $exitCode ? $exitCode : 1);
    $summary = $allPassed || $parsed['passed'] < $parsed['total']
        ? sprintf('%d/%d checks passed', $parsed['passed'], $parsed['total'])
        : sprintf(
            'Failed (%s, exit %d)',
            !$parsed['isValid'] ? 'invalid linter output' : 'non-zero exit',
            $normalizedExitCode,
        );

    return [
        'id' => 'lint',
        'name' => 'Symfony & Doctrine Linters',
        'status' => $allPassed ? 'passed' : 'failed',
        'exitCode' => $normalizedExitCode,
        'durationSeconds' => $duration,
        'summary' => $summary,
        'metrics' => [
            'passed' => $parsed['passed'],
            'total' => $parsed['total'],
        ],
        'output' => truncate_output($fullOutput),
    ];
}

/**
 * @param list<string> $command
 *
 * @return array{
 *     label: string,
 *     exitCode: int,
 *     output: string,
 *     start: float,
 *     end: float,
 * }
 */
function run_docs_command_silent(string $label, array $command): array
{
    $start = microtime(true);
    $process = run(
        $command,
        context: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );
    $end = microtime(true);

    return [
        'label' => $label,
        'exitCode' => $process->getExitCode() ?? 1,
        'output' => sanitize_process_output($process),
        'start' => $start,
        'end' => $end,
    ];
}

/**
 * @param list<array{label: string, exitCode: int, output: string, start: float, end: float}> $results
 *
 * @return array{
 *     id: string,
 *     name: string,
 *     status: string,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     metrics: array<string, int|float|string>,
 *     output: string,
 * }
 */
function build_qa_docs_tool_result(array $results, float $durationSeconds): array
{
    $failed = 0;
    $lastErrorCode = 0;
    $outputs = [];

    foreach ($results as $result) {
        if (0 !== $result['exitCode']) {
            ++$failed;
            $lastErrorCode = $result['exitCode'];
        }
        $outputs[] = sprintf("=== %s (exit %d) ===\n%s", $result['label'], $result['exitCode'], $result['output']);
    }

    $total = count($results);
    $passed = $total - $failed;

    return [
        'id' => 'docs',
        'name' => 'Documentation (Markdown, Links & MkDocs)',
        'status' => 0 === $failed ? 'passed' : 'failed',
        'exitCode' => 0 === $failed ? 0 : $lastErrorCode,
        'durationSeconds' => $durationSeconds,
        'summary' => sprintf('%d/%d checks passed', $passed, $total),
        'metrics' => [
            'passed' => $passed,
            'total' => $total,
        ],
        'output' => truncate_output(implode("\n\n", $outputs)),
    ];
}

/**
 * Base environment variables for QA commands executed in the PHP container.
 * Disables Xdebug by default so QA tools avoid its runtime overhead.
 *
 * @param array<string, string> $overrides
 *
 * @return array<string, string>
 */
function qa_base_env(array $overrides = []): array
{
    return array_merge(['XDEBUG_MODE' => 'off'], $overrides);
}

function run_fast_compact(bool $noFix, bool $noTest, bool $noDocs, int $processes): int
{
    $segments = [];

    if (!$noFix) {
        $csFixResult = run_compact_step(
            'cs-fix',
            ['vendor/bin/php-cs-fixer', 'fix', '--show-progress=none', '--no-ansi'],
            env: qa_base_env(),
        );
        if (!$csFixResult['passed']) {
            emit_compact_failure($csFixResult);

            return 1;
        }
        $segments[] = $csFixResult['summary'];
    }

    $warmupStart = microtime(true);
    $warmupProcess = warmup_dev_cache();
    $warmupDuration = microtime(true) - $warmupStart;
    if (!$warmupProcess->isSuccessful()) {
        emit_compact_failure([
            'id' => 'cache:warmup',
            'passed' => false,
            'exitCode' => $warmupProcess->getExitCode() ?? 1,
            'durationSeconds' => $warmupDuration,
            'summary' => sprintf('cache:warmup (%.1fs)', $warmupDuration),
            'output' => sanitize_process_output($warmupProcess),
        ]);

        return 1;
    }

    $parallelResults = run_fast_parallel_checks($noFix, $noDocs, compact: true);
    $failed = array_values(array_filter(
        $parallelResults,
        static fn (array $result): bool => !$result['passed'],
    ));

    if ([] !== $failed) {
        foreach ($failed as $result) {
            emit_compact_failure($result);
        }

        return 1;
    }

    foreach ($parallelResults as $result) {
        $segments[] = $result['summary'];
    }

    if (!$noTest) {
        $prepareStart = microtime(true);
        $prepareProcess = prepare_test_databases($processes);
        $prepareDuration = microtime(true) - $prepareStart;
        if (!$prepareProcess->isSuccessful()) {
            return emit_compact_failure([
                'id' => 'db:prepare',
                'passed' => false,
                'exitCode' => $prepareProcess->getExitCode() ?? 1,
                'durationSeconds' => $prepareDuration,
                'summary' => sprintf('db:prepare (%.1fs)', $prepareDuration),
                'output' => sanitize_process_output($prepareProcess),
            ]);
        }

        $phpunitResult = run_compact_step(
            'phpunit',
            build_paratest_command(
                processes: $processes,
                extraArgs: ['--no-progress', '--colors=never'],
            ),
            env: qa_base_env(['APP_ENV' => 'test']),
            summaryFormatter: format_compact_phpunit_summary(...),
        );
        if (!$phpunitResult['passed']) {
            emit_compact_failure($phpunitResult);

            return 1;
        }
        $segments[] = $phpunitResult['summary'];
    }

    io()->writeln(format_compact_summary($segments), OutputInterface::OUTPUT_RAW);

    return 0;
}

/**
 * Runs read-only fast QA checks in parallel and returns ordered results:
 * cs (when $noFix), phpstan, arkitect, lint, docs (when !$noDocs).
 *
 * @return list<array{
 *     id: string,
 *     passed: bool,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     output: string,
 * }>
 */
function run_fast_parallel_checks(bool $noFix, bool $noDocs, bool $compact): array
{
    $env = qa_base_env();
    $cwd = context()->workingDirectory;

    $taskKeys = [];
    $callbacks = [];

    if ($noFix) {
        $csCommand = $compact
            ? ['vendor/bin/php-cs-fixer', 'check', '--diff', '--show-progress=none', '--no-ansi']
            : ['vendor/bin/php-cs-fixer', 'check', '--diff'];
        $taskKeys[] = 'cs';
        $callbacks[] = static fn (): array => run_compact_step('cs', $csCommand, env: $env);
    }

    $phpstanCommand = $compact
        ? ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=512M', '--error-format=raw', '--no-ansi']
        : ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=512M'];
    $taskKeys[] = 'phpstan';
    $callbacks[] = static fn (): array => run_compact_step('phpstan', $phpstanCommand, env: $env);

    $arkitectCommand = $compact
        ? ['vendor/bin/phparkitect', 'check', '--no-ansi']
        : ['vendor/bin/phparkitect', 'check'];
    $taskKeys[] = 'arkitect';
    $callbacks[] = static fn (): array => run_compact_step('arkitect', $arkitectCommand, env: $env);

    $taskKeys[] = 'lint';
    $callbacks[] = static fn (): array => run_compact_linters();

    if (!$noDocs) {
        $docsCommands = [
            'docs:lint' => \docs\markdownlint_command($cwd),
            'docs:links' => \docs\lychee_command($cwd),
        ];
        foreach ($docsCommands as $label => $command) {
            $taskKeys[] = $label;
            $callbacks[] = static fn (): array => run_docs_command_silent($label, $command);
        }
    }

    $parallelRawResults = parallel(...$callbacks);
    /** @var array<string, array<string, mixed>> $resultsByKey */
    $resultsByKey = [];
    foreach ($taskKeys as $index => $key) {
        $resultsByKey[$key] = $parallelRawResults[$index];
    }

    $ordered = [];
    if ($noFix) {
        $ordered[] = $resultsByKey['cs'];
    }
    $ordered[] = $resultsByKey['phpstan'];
    $ordered[] = $resultsByKey['arkitect'];
    $ordered[] = $resultsByKey['lint'];

    if (!$noDocs) {
        /** @var list<array{label: string, exitCode: int, output: string, start: float, end: float}> $docsResults */
        $docsResults = [
            $resultsByKey['docs:lint'],
            $resultsByKey['docs:links'],
        ];
        $ordered[] = aggregate_fast_docs_results($docsResults);
    }

    return $ordered;
}

/**
 * @param list<array{label: string, exitCode: int, output: string, start: float, end: float}> $results
 *
 * @return array{
 *     id: string,
 *     passed: bool,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     output: string,
 * }
 */
function aggregate_fast_docs_results(array $results): array
{
    $total = count($results);
    $passedCount = 0;
    $exitCode = 0;
    $failedOutputs = [];

    foreach ($results as $result) {
        if (0 === $result['exitCode']) {
            ++$passedCount;
        } else {
            if (0 === $exitCode) {
                $exitCode = $result['exitCode'];
            }
            $failedOutputs[] = sprintf("=== %s (exit %d) ===\n%s", $result['label'], $result['exitCode'], $result['output']);
        }
    }

    $duration = max(array_column($results, 'end')) - min(array_column($results, 'start'));
    $passed = $passedCount === $total;

    return [
        'id' => 'docs',
        'passed' => $passed,
        'exitCode' => $passed ? 0 : (0 !== $exitCode ? $exitCode : 1),
        'durationSeconds' => $duration,
        'summary' => sprintf('docs %d/%d (%.1fs)', $passedCount, $total, $duration),
        'output' => $passed ? '' : truncate_output(implode("\n\n", $failedOutputs)),
    ];
}

/**
 * @param list<string>                           $command
 * @param array<string, string>                  $env
 * @param (callable(string, float): string)|null $summaryFormatter
 *
 * @return array{
 *     id: string,
 *     passed: bool,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     output: string,
 * }
 */
function run_compact_step(
    string $id,
    array $command,
    array $env = [],
    bool $inContainer = true,
    ?callable $summaryFormatter = null,
): array {
    $start = microtime(true);
    $quietContext = context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet();

    $process = $inContainer
        ? \docker_exec($command, env: $env, c: $quietContext)
        : run($command, context: $quietContext);

    $duration = microtime(true) - $start;
    $exitCode = $process->getExitCode() ?? 1;
    $passed = 0 === $exitCode;
    $output = sanitize_process_output($process);
    $summary = null !== $summaryFormatter
        ? $summaryFormatter($output, $duration)
        : sprintf('%s (%.1fs)', $id, $duration);

    return [
        'id' => $id,
        'passed' => $passed,
        'exitCode' => $exitCode,
        'durationSeconds' => $duration,
        'summary' => $summary,
        'output' => $output,
    ];
}

/**
 * @return array{
 *     id: string,
 *     passed: bool,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     output: string,
 * }
 */
function run_compact_linters(): array
{
    $start = microtime(true);
    $process = \docker_exec(
        ['scripts/qa-lint.sh'],
        env: qa_base_env(),
        c: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );

    $duration = microtime(true) - $start;
    $exitCode = $process->getExitCode() ?? 1;
    $fullOutput = raw_sanitized_process_output($process);
    $parsed = parse_qa_lint_output($fullOutput);
    $passed = 0 === $exitCode && $parsed['isValid'] && $parsed['passed'] === $parsed['total'];
    $normalizedExitCode = $passed ? 0 : (0 !== $exitCode ? $exitCode : 1);
    $summary = $passed || $parsed['passed'] < $parsed['total']
        ? sprintf('lint %d/%d (%.1fs)', $parsed['passed'], $parsed['total'], $duration)
        : sprintf(
            'lint failed (%s, %.1fs)',
            !$parsed['isValid'] ? 'invalid output' : sprintf('exit %d', $normalizedExitCode),
            $duration,
        );

    return [
        'id' => 'lint',
        'passed' => $passed,
        'exitCode' => $normalizedExitCode,
        'durationSeconds' => $duration,
        'summary' => $summary,
        'output' => $passed ? '' : truncate_output($fullOutput),
    ];
}

function format_file_count(int $count): string
{
    return sprintf('%d %s', $count, 1 === $count ? 'file' : 'files');
}

function parse_cs_checked_file_count(string $output): ?int
{
    if (1 === preg_match('/^(?:Found|Fixed)\s+\d+\s+of\s+(\d+)\s+files?\b/mi', $output, $matches)) {
        return (int) $matches[1];
    }

    return null;
}

function parse_phpunit_test_count(string $output): ?int
{
    if (1 === preg_match('/^OK\s*\((\d+)\s+tests?\b/mi', $output, $matches)) {
        return (int) $matches[1];
    }

    if (1 === preg_match('/^Tests:\s*(\d+)\b/mi', $output, $matches)) {
        return (int) $matches[1];
    }

    return null;
}

/**
 * Extracts non-passing issue counters (e.g. skipped, incomplete, risky) from a PHPUnit summary line.
 *
 * @return list<string>
 */
function parse_phpunit_issues(string $output): array
{
    if (1 !== preg_match('/^Tests:\s*\d+[^\n]*$/mi', $output, $lineMatch)) {
        return [];
    }

    $summaryLine = $lineMatch[0];
    $issues = [];
    foreach (['Errors', 'Failures', 'Warnings', 'Deprecations', 'Notices', 'Skipped', 'Incomplete', 'Risky'] as $metric) {
        if (1 === preg_match('/\b'.$metric.':\s*(\d+)\b/i', $summaryLine, $match) && (int) $match[1] > 0) {
            $issues[] = sprintf('%d %s', (int) $match[1], strtolower($metric));
        }
    }

    return $issues;
}

function format_compact_phpunit_summary(string $output, float $duration): string
{
    $count = parse_phpunit_test_count($output);
    $issues = parse_phpunit_issues($output);
    $hasIssuesBanner = 1 === preg_match('/^OK,\s*but\b/mi', $output);

    if (null !== $count) {
        $detail = '';
        if ([] !== $issues) {
            $detail = ', '.implode(', ', $issues);
        } elseif ($hasIssuesBanner) {
            $detail = ', issues';
        }

        return sprintf('phpunit %d/%d%s (%.1fs)', $count, $count, $detail, $duration);
    }

    if ($hasIssuesBanner) {
        return sprintf('phpunit issues (%.1fs)', $duration);
    }

    return sprintf('phpunit (%.1fs)', $duration);
}

/**
 * @param list<string> $segments
 */
function format_compact_summary(array $segments): string
{
    return 'PASS '.implode(' | ', $segments);
}

/**
 * @param array{
 *     id: string,
 *     passed: bool,
 *     exitCode: int,
 *     durationSeconds: float,
 *     summary: string,
 *     output: string,
 * } $result
 */
function emit_compact_failure(array $result): int
{
    io()->writeln(
        sprintf('FAIL %s (%.1fs, exit %d)', $result['id'], $result['durationSeconds'], $result['exitCode']),
        OutputInterface::OUTPUT_RAW,
    );

    if ('' !== $result['output']) {
        io()->writeln($result['output'], OutputInterface::OUTPUT_RAW);
    }

    return 0 !== $result['exitCode'] ? $result['exitCode'] : 1;
}

function resolve_git_commit_sha(string $cwd, string $ref): ?string
{
    if ('' === trim($ref) || str_starts_with($ref, '-')) {
        return null;
    }

    $process = run(
        ['git', '-C', $cwd, 'rev-parse', '--verify', '--quiet', '--end-of-options', $ref.'^{commit}'],
        context: context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet(),
    );

    if (!$process->isSuccessful()) {
        return null;
    }

    $sha = trim($process->getOutput());

    return 1 === preg_match('/^[0-9a-f]{40,64}$/i', $sha) ? $sha : null;
}

/**
 * Collects modified, added, renamed and untracked PHP files existing on disk.
 *
 * @return list<string>
 */
function collect_changed_php_files(string $cwd, ?string $baseSha): array
{
    $quietContext = context()->withAllowFailure()->withTty(false)->withPty(false)->withQuiet();
    $candidates = [];

    $statusProcess = run(
        ['git', '-C', $cwd, 'status', '--porcelain', '-z', '--untracked-files=all'],
        context: $quietContext,
    );
    if (!$statusProcess->isSuccessful()) {
        throw new \RuntimeException(sprintf('git status failed (exit %d)', $statusProcess->getExitCode() ?? 1));
    }

    $rawStatus = $statusProcess->getOutput();
    if ('' !== $rawStatus) {
        $tokens = explode("\0", $rawStatus);
        $count = count($tokens);

        for ($i = 0; $i < $count; ++$i) {
            $entry = $tokens[$i];
            if (\strlen($entry) < 4) {
                continue;
            }

            $x = $entry[0];
            $y = $entry[1];
            $path = substr($entry, 3);

            // In `git status --porcelain -z`, rename/copy entries emit `XY NEW\0OLD\0`.
            if ('R' === $x || 'C' === $x || 'R' === $y || 'C' === $y) {
                ++$i;
            }

            if ('D' === $x || 'D' === $y) {
                continue;
            }

            $candidates[] = $path;
        }
    }

    if (null !== $baseSha) {
        $diffProcess = run(
            ['git', '-C', $cwd, 'diff', '--name-only', '--diff-filter=ACMR', '-z', $baseSha.'...HEAD', '--'],
            context: $quietContext,
        );
        if (!$diffProcess->isSuccessful()) {
            throw new \RuntimeException(sprintf('git diff failed (exit %d)', $diffProcess->getExitCode() ?? 1));
        }

        $rawDiff = $diffProcess->getOutput();
        if ('' !== $rawDiff) {
            foreach (explode("\0", $rawDiff) as $path) {
                if ('' !== $path) {
                    $candidates[] = $path;
                }
            }
        }
    }

    $files = [];
    foreach ($candidates as $path) {
        // Only PHP files under api/ exist inside the PHP container (/app).
        if (!str_starts_with($path, 'api/') || !str_ends_with($path, '.php')) {
            continue;
        }

        if (!is_file($cwd.'/'.$path)) {
            continue;
        }

        $containerPath = substr($path, 4);
        $files[$containerPath] = true;
    }

    $result = array_keys($files);
    sort($result, \SORT_STRING);

    return $result;
}

/**
 * Filters PHP file paths to the exact analysis scope defined in phpstan.dist.neon.
 *
 * @param list<string> $phpFiles
 *
 * @return list<string>
 */
function filter_phpstan_files(array $phpFiles): array
{
    $scoped = [];

    foreach ($phpFiles as $path) {
        if (\in_array($path, QA_PHPSTAN_EXCLUDED_PATHS, true)) {
            continue;
        }

        foreach (QA_PHPSTAN_PATHS as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $scoped[] = $path;
                break;
            }
        }
    }

    return $scoped;
}

/**
 * Returns true when at least one modified PHP file impacts PHPArkitect rules.
 *
 * @param list<string> $phpFiles
 */
function should_run_arkitect_on_changed_files(array $phpFiles): bool
{
    foreach ($phpFiles as $path) {
        if ('phparkitect.php' === $path || str_starts_with($path, 'src/')) {
            return true;
        }
    }

    return false;
}

function strip_ansi(string $text): string
{
    // Strip OSC sequences (BEL or ST terminated) and CSI sequences (ECMA-48).
    $cleaned = (string) preg_replace(
        '/\e\][^\x07\e]*(?:\x07|\e\\\\)|\e\[[0-?]*[ -\/]*[@-~]/',
        '',
        $text,
    );

    return str_replace(["\r\n", "\r"], "\n", $cleaned);
}

function raw_sanitized_process_output(Process $process): string
{
    $combined = trim($process->getOutput()."\n".$process->getErrorOutput());

    return trim(strip_ansi($combined));
}

function sanitize_process_output(Process $process): string
{
    return truncate_output(raw_sanitized_process_output($process));
}

function truncate_output(string $output): string
{
    if (\strlen($output) <= QA_MAX_OUTPUT_LENGTH) {
        return $output;
    }

    return substr($output, 0, QA_MAX_OUTPUT_LENGTH)."\n\n[output truncated]";
}

/**
 * Aggregates JUnit counters over top-level <testsuite> nodes without double-counting nested suites.
 *
 * @return array<string, int|float>
 */
function parse_phpunit_junit(?string $rawXml): array
{
    if (null === $rawXml || '' === trim($rawXml)) {
        return [];
    }

    $xml = @simplexml_load_string($rawXml);
    if (false === $xml) {
        return [];
    }

    $rootName = $xml->getName();
    $nodes = [];

    if ('testsuites' === $rootName) {
        foreach ($xml->testsuite as $suite) {
            $nodes[] = $suite;
        }
        if ([] === $nodes) {
            $rootAttributes = $xml->attributes();
            if (null === $rootAttributes || !isset($rootAttributes['tests'])) {
                return [];
            }
            $nodes[] = $xml;
        }
    } elseif ('testsuite' === $rootName) {
        $nodes[] = $xml;
    } else {
        return [];
    }

    $totals = [
        'tests' => 0,
        'assertions' => 0,
        'failures' => 0,
        'errors' => 0,
        'skipped' => 0,
    ];
    $foundAttributes = false;

    foreach ($nodes as $node) {
        $attributes = $node->attributes();
        if (null === $attributes) {
            continue;
        }

        $foundAttributes = true;
        $totals['tests'] += (int) ($attributes['tests'] ?? 0);
        $totals['assertions'] += (int) ($attributes['assertions'] ?? 0);
        $totals['failures'] += (int) ($attributes['failures'] ?? 0);
        $totals['errors'] += (int) ($attributes['errors'] ?? 0);
        $totals['skipped'] += (int) ($attributes['skipped'] ?? 0);
    }

    return $foundAttributes ? $totals : [];
}

/**
 * @return array<string, int|float>
 */
function parse_clover_coverage(?string $rawXml): array
{
    if (null === $rawXml || '' === trim($rawXml)) {
        return [];
    }

    $xml = @simplexml_load_string($rawXml);
    if (false === $xml || !isset($xml->project->metrics)) {
        return [];
    }

    $metrics = $xml->project->metrics->attributes();
    if (null === $metrics) {
        return [];
    }

    $statements = (int) ($metrics['statements'] ?? 0);
    $coveredStatements = (int) ($metrics['coveredstatements'] ?? 0);
    $methods = (int) ($metrics['methods'] ?? 0);
    $coveredMethods = (int) ($metrics['coveredmethods'] ?? 0);

    return [
        'statements' => $statements,
        'coveredStatements' => $coveredStatements,
        'lineCoveragePercent' => $statements > 0 ? round(($coveredStatements / $statements) * 100, 2) : 0.0,
        'methods' => $methods,
        'coveredMethods' => $coveredMethods,
        'methodCoveragePercent' => $methods > 0 ? round(($coveredMethods / $methods) * 100, 2) : 0.0,
    ];
}

/**
 * @param array<string, int|float|string> $metrics
 */
function format_phpunit_summary(array $metrics, string $status): string
{
    if ([] === $metrics) {
        return 'passed' === $status ? 'Passed' : 'Failed';
    }

    $parts = [];
    if (isset($metrics['tests'])) {
        $parts[] = sprintf('%d tests, %d assertions', (int) $metrics['tests'], (int) ($metrics['assertions'] ?? 0));
    }
    $issues = (int) ($metrics['failures'] ?? 0) + (int) ($metrics['errors'] ?? 0);
    if ($issues > 0) {
        $parts[] = sprintf('%d failed', $issues);
    }
    if (isset($metrics['lineCoveragePercent'])) {
        $parts[] = sprintf('%.2f%% lines covered', (float) $metrics['lineCoveragePercent']);
    }

    return implode(' · ', $parts);
}

/**
 * @return array<string, int|float>
 */
function parse_infection_summary(?string $raw): array
{
    if (null === $raw || '' === trim($raw)) {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!\is_array($decoded) || !\is_array($decoded['stats'] ?? null)) {
        return [];
    }

    $stats = $decoded['stats'];

    return [
        'totalMutants' => (int) ($stats['totalMutantsCount'] ?? 0),
        'killed' => (int) ($stats['killedCount'] ?? 0),
        'escaped' => (int) ($stats['escapedCount'] ?? 0),
        'uncovered' => (int) ($stats['uncoveredCount'] ?? 0),
        'msi' => round((float) ($stats['msi'] ?? 0.0), 2),
        'coveredCodeMsi' => round((float) ($stats['coveredCodeMsi'] ?? 0.0), 2),
    ];
}

/**
 * @param array<string, int|float|string> $metrics
 */
function format_infection_summary(array $metrics, string $status): string
{
    if ([] === $metrics) {
        return 'passed' === $status ? 'Passed' : 'Failed';
    }

    return sprintf(
        'MSI %.2f%% (covered %.2f%%) · %d killed / %d total',
        (float) ($metrics['msi'] ?? 0.0),
        (float) ($metrics['coveredCodeMsi'] ?? 0.0),
        (int) ($metrics['killed'] ?? 0),
        (int) ($metrics['totalMutants'] ?? 0),
    );
}

/**
 * @return array{branch: ?string, commit: ?string}
 */
function resolve_git_metadata(): array
{
    $dir = context()->workingDirectory;
    $branch = trim(capture(
        ['git', '-C', $dir, 'rev-parse', '--abbrev-ref', 'HEAD'],
        context: context()->withAllowFailure(),
    ));
    $commit = trim(capture(
        ['git', '-C', $dir, 'rev-parse', '--short', 'HEAD'],
        context: context()->withAllowFailure(),
    ));

    return [
        'branch' => '' !== $branch ? $branch : null,
        'commit' => '' !== $commit ? $commit : null,
    ];
}

/**
 * @param array<string, mixed> $report
 *
 * @return array<string, mixed>
 */
function build_qa_summary_report(array $report): array
{
    $summary = $report;
    if (isset($summary['tools']) && \is_array($summary['tools'])) {
        $summary['tools'] = array_map(
            static function (mixed $tool): mixed {
                if (!\is_array($tool)) {
                    return $tool;
                }
                unset($tool['output']);

                return $tool;
            },
            $summary['tools'],
        );
    }

    return $summary;
}

/**
 * @param array<string, mixed> $report
 */
function write_qa_reports(string $qaDir, array $report): void
{
    $flags = \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR;

    container_write_file($qaDir.'/report.json', json_encode($report, $flags)."\n");
    container_write_file($qaDir.'/summary.json', json_encode(build_qa_summary_report($report), $flags)."\n");

    $historyPath = $qaDir.'/history.json';
    $history = [];
    $rawHistory = container_read_file($historyPath);
    if (null !== $rawHistory && '' !== trim($rawHistory)) {
        $decoded = json_decode($rawHistory, true);
        if (\is_array($decoded)) {
            $history = array_values(array_filter($decoded, '\is_array'));
        }
    }

    array_unshift($history, $report);
    $history = \array_slice($history, 0, QA_HISTORY_LIMIT);

    container_write_file($historyPath, json_encode($history, $flags)."\n");
}

/**
 * @param array<string, mixed> $report
 */
function render_qa_summary(array $report): void
{
    $rows = [];
    foreach ($report['tools'] as $tool) {
        $statusLabel = match ($tool['status']) {
            'passed' => 'PASSED',
            'skipped' => 'SKIPPED',
            default => 'FAILED',
        };
        $rows[] = [
            $tool['name'],
            $statusLabel,
            'skipped' === $tool['status'] ? '—' : sprintf('%.2fs', $tool['durationSeconds']),
            $tool['summary'],
        ];
    }

    io()->section('QA Report Summary');
    io()->table(['Tool', 'Status', 'Duration', 'Summary'], $rows);

    $endpoints = \resolve_stack_endpoints();
    $baseUrl = '443' === $endpoints['https_port']
        ? 'https://localhost'
        : sprintf('https://localhost:%s', $endpoints['https_port']);

    io()->listing([
        sprintf('QA Dashboard: %s/qa', $baseUrl),
        sprintf('QA JSON:      %s/qa.json', $baseUrl),
        sprintf('Coverage:     %s/qa/coverage/', $baseUrl),
        sprintf('Infection:    %s/qa/infection', $baseUrl),
        sprintf('Docs:         %s/qa/docs/', $baseUrl),
    ]);

    if ('passed' === $report['status']) {
        io()->success(sprintf('QA passed in %.2fs', $report['durationSeconds']));
    } else {
        io()->error(sprintf('QA failed (%d/%d tools failed) in %.2fs', $report['summary']['failed'], $report['summary']['total'], $report['durationSeconds']));
    }
}
