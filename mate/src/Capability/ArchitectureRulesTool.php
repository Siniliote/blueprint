<?php

declare(strict_types=1);

namespace Mate\Capability;

use Mate\Service\ProjectClassScanner;
use Symfony\AI\Mate\Attribute\MateTool;
use Symfony\AI\Mate\Encoding\ResponseEncoder;
use Symfony\Component\Process\Process;

/**
 * Exposes PHPArkitect architectural rules and optionally runs compliance checks.
 */
final readonly class ArchitectureRulesTool
{
    public function __construct(
        private ProjectClassScanner $scanner,
    ) {
    }

    /**
     * @api
     *
     * @param bool $runCheck when true, executes PHPArkitect against the codebase and returns structured violations
     */
    #[MateTool(
        name: 'architecture-rules',
        title: 'Architecture Rules & Compliance',
        description: 'Lists the architectural constraints declared in phparkitect.php and optionally runs PHPArkitect to return structured violations.',
    )]
    public function rules(bool $runCheck = false): string
    {
        return ResponseEncoder::encode($this->buildReport($runCheck));
    }

    /**
     * @return array<string, mixed>
     */
    public function buildReport(bool $runCheck = false): array
    {
        $rootDir = rtrim($this->scanner->rootDir(), '/');
        $configPath = $rootDir.'/phparkitect.php';
        $declaredRules = $this->parseDeclaredRules($configPath);

        $report = [
            'config_file' => 'phparkitect.php',
            'rule_count' => \count($declaredRules),
            'rules' => $declaredRules,
        ];

        if ($runCheck) {
            $report['check'] = $this->runPhpArkitect($rootDir);
        }

        return $report;
    }

    /**
     * @return list<array{index: int, rationale: string}>
     */
    private function parseDeclaredRules(string $configPath): array
    {
        if (!is_file($configPath)) {
            return [];
        }

        $content = file_get_contents($configPath);
        if (false === $content) {
            return [];
        }

        preg_match_all('/->because\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $content, $matches);

        $rules = [];
        foreach ($matches[1] as $index => $rationale) {
            $rules[] = [
                'index' => $index + 1,
                'rationale' => $rationale,
            ];
        }

        return $rules;
    }

    /**
     * @return array{passed: bool, exit_code: int, violation_count: int, violations: list<array{class: string, messages: list<string>}>, error: ?string}
     */
    private function runPhpArkitect(string $rootDir): array
    {
        $binary = $rootDir.'/vendor/bin/phparkitect';
        if (!is_file($binary)) {
            return [
                'passed' => false,
                'exit_code' => 127,
                'violation_count' => 0,
                'violations' => [],
                'error' => 'PHPArkitect binary not found at vendor/bin/phparkitect.',
            ];
        }

        $process = new Process(
            [\PHP_BINARY, $binary, 'check', '--config=phparkitect.php', '--no-ansi'],
            $rootDir,
            timeout: 60,
        );
        $process->run();

        $output = trim($process->getOutput().\PHP_EOL.$process->getErrorOutput());
        $violations = $this->parseViolations($output);
        $exitCode = $process->getExitCode() ?? 1;

        return [
            'passed' => 0 === $exitCode,
            'exit_code' => $exitCode,
            'violation_count' => array_sum(array_map(static fn (array $v): int => \count($v['messages']), $violations)),
            'violations' => $violations,
            'error' => 0 !== $exitCode && [] === $violations ? $output : null,
        ];
    }

    /**
     * @return list<array{class: string, messages: list<string>}>
     */
    private function parseViolations(string $output): array
    {
        $violations = [];
        $currentClass = null;

        $lines = preg_split('/\r?\n/', $output);
        foreach (\is_array($lines) ? $lines : [] as $line) {
            if (1 === preg_match('/^([A-Za-z0-9_\\\\]+)\s+has\s+\d+\s+violations?$/', trim($line), $matches)) {
                $currentClass = $matches[1];
                $violations[$currentClass] = [];
                continue;
            }

            if (null !== $currentClass && 1 === preg_match('/^\s+(.+)$/', $line, $matches)) {
                $message = trim($matches[1]);
                if ('' !== $message) {
                    $violations[$currentClass][] = $message;
                }
            }
        }

        $result = [];
        foreach ($violations as $class => $messages) {
            $result[] = [
                'class' => $class,
                'messages' => $messages,
            ];
        }

        return $result;
    }
}
