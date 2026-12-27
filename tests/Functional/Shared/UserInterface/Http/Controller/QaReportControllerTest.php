<?php

declare(strict_types=1);

namespace App\Tests\Functional\Shared\UserInterface\Http\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class QaReportControllerTest extends WebTestCase
{
    private string $qaDir;
    private string $docsDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->qaDir = sys_get_temp_dir().'/blueprint_qa_test_'.bin2hex(random_bytes(8));
        $this->docsDir = sys_get_temp_dir().'/blueprint_docs_test_'.bin2hex(random_bytes(8));
        $_ENV['QA_REPORT_DIR'] = $this->qaDir;
        $_SERVER['QA_REPORT_DIR'] = $this->qaDir;
        $_ENV['DOCS_BUILD_DIR'] = $this->docsDir;
        $_SERVER['DOCS_BUILD_DIR'] = $this->docsDir;
    }

    protected function tearDown(): void
    {
        unset(
            $_ENV['QA_REPORT_DIR'],
            $_SERVER['QA_REPORT_DIR'],
            $_ENV['DOCS_BUILD_DIR'],
            $_SERVER['DOCS_BUILD_DIR'],
        );
        $this->removeDirectory($this->qaDir);
        $this->removeDirectory($this->docsDir);

        parent::tearDown();
    }

    public function testEmptyStateWhenNoReportExists(): void
    {
        $client = self::createClient();

        $client->request('GET', '/qa');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('No QA Report Available', (string) $client->getResponse()->getContent());

        $client->request('GET', '/qa.json');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $client->request('GET', '/qa/infection');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $client->request('GET', '/qa/coverage/');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $client->request('GET', '/qa/docs/');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testDashboardJsonHistoryAndArtifacts(): void
    {
        $this->seedQaArtifacts();

        $client = self::createClient();

        // Dashboard shows latest run and links
        $client->request('GET', '/qa');
        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('run-2', $html);
        self::assertStringContainsString('91.5%', $html);
        self::assertStringContainsString('84.2%', $html);
        self::assertStringContainsString('/qa/coverage/', $html);
        self::assertStringContainsString('/qa/infection', $html);
        self::assertStringContainsString('/qa/docs/', $html);

        // Selecting an older run from history
        $client->request('GET', '/qa?run=run-1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('run-1', (string) $client->getResponse()->getContent());

        // JSON endpoint returns latest + history
        $client->request('GET', '/qa.json');
        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertIsArray($payload['latest']);
        self::assertIsArray($payload['history']);
        self::assertSame('run-2', $payload['latest']['id']);
        self::assertCount(2, $payload['history']);

        // JSON endpoint for a specific run
        $client->request('GET', '/qa.json?run=run-1');
        self::assertResponseIsSuccessful();
        $runPayload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($runPayload);
        self::assertSame('run-1', $runPayload['id']);

        $client->request('GET', '/qa.json?run=unknown');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        // Coverage redirect, index, CSS asset, and traversal protection
        $client->request('GET', '/qa/coverage');
        self::assertResponseRedirects('http://localhost/qa/coverage/', Response::HTTP_MOVED_PERMANENTLY);

        $client->request('GET', '/qa/coverage/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Coverage Index', $client->getInternalResponse()->getContent());

        $client->request('GET', '/qa/coverage/_css/app.css');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/css', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('color: #000', $client->getInternalResponse()->getContent());

        $client->request('GET', '/qa/coverage/../../composer.json');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        // Infection HTML report
        $client->request('GET', '/qa/infection');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Infection Report', $client->getInternalResponse()->getContent());

        // Static HTML documentation index, asset, and traversal protection
        $client->request('GET', '/qa/docs');
        self::assertResponseRedirects('http://localhost/qa/docs/', Response::HTTP_MOVED_PERMANENTLY);

        $client->request('GET', '/qa/docs/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Docs Index', $client->getInternalResponse()->getContent());

        $client->request('GET', '/qa/docs/assets/site.css');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/css', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('color: #111', $client->getInternalResponse()->getContent());

        $client->request('GET', '/qa/docs/../../composer.json');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testDashboardRendersSkippedToolsAndStaleArtifactIndicator(): void
    {
        mkdir($this->qaDir, 0775, true);

        $run = [
            'id' => 'run-skipped',
            'generatedAt' => '2026-12-26T19:00:00+01:00',
            'status' => 'passed',
            'durationSeconds' => 3.4,
            'git' => ['branch' => 'feat/ui', 'commit' => 'def5678'],
            'summary' => ['total' => 2, 'passed' => 1, 'failed' => 0, 'skipped' => 1],
            'artifacts' => ['coverage' => false, 'infection' => false],
            'tools' => [
                [
                    'id' => 'phpunit',
                    'name' => 'PHPUnit',
                    'status' => 'passed',
                    'exitCode' => 0,
                    'durationSeconds' => 3.4,
                    'summary' => '42 tests, 120 assertions',
                    'metrics' => ['tests' => 42],
                    'output' => 'OK (42 tests)',
                ],
                [
                    'id' => 'infection',
                    'name' => 'Infection',
                    'status' => 'skipped',
                    'exitCode' => 0,
                    'durationSeconds' => 0.0,
                    'summary' => 'Skipped (--no-infection)',
                    'metrics' => [],
                    'output' => '',
                ],
            ],
        ];

        $flags = \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR;
        file_put_contents($this->qaDir.'/report.json', json_encode($run, $flags));
        file_put_contents($this->qaDir.'/history.json', json_encode([$run], $flags));
        file_put_contents($this->qaDir.'/infection.html', '<html><body>Previous Infection Report</body></html>');

        $client = self::createClient();
        $client->request('GET', '/qa');
        self::assertResponseIsSuccessful();

        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Skipped (--no-infection)', $html);
        self::assertStringContainsString('badge-skipped', $html);
        self::assertStringContainsString('1 skipped', $html);
        self::assertStringContainsString('previous run', $html);
    }

    private function seedQaArtifacts(): void
    {
        mkdir($this->qaDir.'/coverage/_css', 0775, true);
        mkdir($this->docsDir.'/assets', 0775, true);

        $run2 = [
            'id' => 'run-2',
            'generatedAt' => '2026-12-26T18:30:00+01:00',
            'status' => 'passed',
            'durationSeconds' => 12.5,
            'git' => ['branch' => 'main', 'commit' => 'abc1234'],
            'summary' => ['total' => 3, 'passed' => 3, 'failed' => 0],
            'artifacts' => ['coverage' => true, 'infection' => true, 'docs' => true],
            'tools' => [
                [
                    'id' => 'docs',
                    'name' => 'Documentation (Markdown, Links & MkDocs)',
                    'status' => 'passed',
                    'exitCode' => 0,
                    'durationSeconds' => 1.5,
                    'summary' => '3/3 checks passed',
                    'metrics' => ['passed' => 3, 'total' => 3],
                    'output' => 'Summary: 0 issues in 0 files',
                ],
                [
                    'id' => 'phpunit',
                    'name' => 'PHPUnit & Coverage',
                    'status' => 'passed',
                    'exitCode' => 0,
                    'durationSeconds' => 4.2,
                    'summary' => '42 tests, 120 assertions · 91.50% lines covered',
                    'metrics' => ['tests' => 42, 'lineCoveragePercent' => 91.5],
                    'output' => 'OK (42 tests)',
                ],
                [
                    'id' => 'infection',
                    'name' => 'Infection',
                    'status' => 'passed',
                    'exitCode' => 0,
                    'durationSeconds' => 8.3,
                    'summary' => 'MSI 84.20%',
                    'metrics' => ['msi' => 84.2, 'coveredCodeMsi' => 89.0],
                    'output' => 'MSI: 84.2%',
                ],
            ],
        ];

        $run1 = $run2;
        $run1['id'] = 'run-1';
        $run1['generatedAt'] = '2026-12-26T17:00:00+01:00';
        $run1['status'] = 'failed';

        $flags = \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR;
        file_put_contents($this->qaDir.'/report.json', json_encode($run2, $flags));
        file_put_contents($this->qaDir.'/history.json', json_encode([$run2, $run1], $flags));
        file_put_contents($this->qaDir.'/coverage/index.html', '<html><body>Coverage Index</body></html>');
        file_put_contents($this->qaDir.'/coverage/_css/app.css', 'body { color: #000; }');
        file_put_contents($this->qaDir.'/infection.html', '<html><body>Infection Report</body></html>');
        file_put_contents($this->docsDir.'/index.html', '<html><body>Docs Index</body></html>');
        file_put_contents($this->docsDir.'/assets/site.css', 'body { color: #111; }');
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var \SplFileInfo $item */
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
