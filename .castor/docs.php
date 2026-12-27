<?php

declare(strict_types=1);

namespace docs;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\capture;
use function Castor\context;
use function Castor\io;
use function Castor\run;

const MARKDOWNLINT_IMAGE = 'davidanson/markdownlint-cli2:v0.25.0';
const LYCHEE_IMAGE = 'lycheeverse/lychee:0.24.2';
const MKDOCS_IMAGE = 'squidfunk/mkdocs-material:9.8.3';
const DOCS_BUILD_DIR = 'build/docs';

/**
 * @return list<string>
 */
function doc_targets(): array
{
    return [
        'docs',
        'README.md',
        'AGENTS.md',
        'PROJECT.md',
        'CONTEXT.md',
        'ISSUE.md',
    ];
}

function host_docker_user(): string
{
    $uid = trim(capture(['id', '-u']));
    $gid = trim(capture(['id', '-g']));

    return $uid.':'.$gid;
}

#[AsTask(description: 'Lint Markdown documentation files using markdownlint-cli2 in Docker', aliases: ['docs-lint'])]
function lint(): void
{
    io()->section('Linting Markdown documentation');

    $cwd = context()->workingDirectory;
    $globs = array_map(
        static fn (string $target): string => 'docs' === $target ? 'docs/**/*.md' : $target,
        doc_targets(),
    );

    run([
        'docker', 'run', '--rm',
        '-v', $cwd.':/workdir:ro',
        '-w', '/workdir',
        MARKDOWNLINT_IMAGE,
        ...$globs,
    ]);
}

#[AsTask(description: 'Check internal links and anchors in documentation using lychee in Docker', aliases: ['docs-links'])]
function links(): void
{
    io()->section('Checking internal documentation links');

    $cwd = context()->workingDirectory;

    run([
        'docker', 'run', '--rm',
        '-v', $cwd.':/workdir:ro',
        '-w', '/workdir',
        LYCHEE_IMAGE,
        '--offline',
        '--no-progress',
        '--include-fragments',
        ...doc_targets(),
    ]);
}

#[AsTask(description: 'Run all fast documentation checks (Markdown lint and internal links)', aliases: ['docs-check'])]
function check(): void
{
    lint();
    links();
}

#[AsTask(description: 'Build the static HTML documentation site into build/docs/ using MkDocs Material', aliases: ['docs-build'])]
function build(
    #[AsOption(name: 'no-openapi', description: 'Skip exporting openapi.json from the PHP container')]
    bool $noOpenApi = false,
): void {
    io()->section('Building static HTML documentation (MkDocs Material)');

    $cwd = context()->workingDirectory;
    $buildDir = $cwd.'/'.DOCS_BUILD_DIR;

    if (!is_dir($buildDir)) {
        mkdir($buildDir, 0775, true);
    }

    run([
        'docker', 'run', '--rm',
        '-e', 'NO_MKDOCS_2_WARNING=1',
        '--user', host_docker_user(),
        '-v', $cwd.':/docs',
        '-w', '/docs',
        MKDOCS_IMAGE,
        'build',
        '--strict',
        '-d', DOCS_BUILD_DIR,
    ]);

    if (!$noOpenApi) {
        io()->section('Exporting OpenAPI specification to build/docs/openapi.json');

        $process = \docker_exec(
            ['php', 'bin/console', 'nelmio:apidoc:dump', '--format=json'],
            c: context()->withQuiet(),
        );

        $openApiJson = $process->getOutput();

        if (!json_validate($openApiJson)) {
            throw new \RuntimeException('nelmio:apidoc:dump did not return valid JSON.');
        }

        if (false === file_put_contents($buildDir.'/openapi.json', $openApiJson)) {
            throw new \RuntimeException('Unable to write '.$buildDir.'/openapi.json.');
        }
    }

    io()->success('Documentation built in '.DOCS_BUILD_DIR.'/');
}

#[AsTask(description: 'Serve the documentation locally with live reload via MkDocs Material', aliases: ['docs-serve'])]
function serve(
    #[AsOption(description: 'Host port to bind the documentation preview server')]
    int $port = 8000,
    #[AsOption(name: 'no-openapi', description: 'Skip exporting openapi.json before starting the preview server')]
    bool $noOpenApi = false,
): void {
    io()->title('Serving documentation on http://127.0.0.1:'.$port);

    $cwd = context()->workingDirectory;

    if (!$noOpenApi) {
        try {
            $process = \docker_exec(
                ['php', 'bin/console', 'nelmio:apidoc:dump', '--format=json'],
                c: context()->withQuiet()->withAllowFailure(),
            );
            $openApiJson = $process->getOutput();

            if ($process->isSuccessful() && json_validate($openApiJson)) {
                file_put_contents($cwd.'/docs/openapi.json', $openApiJson);
                io()->note('OpenAPI schema exported to docs/openapi.json (gitignored) for local preview.');
            } else {
                io()->warning('Unable to export openapi.json from PHP container; API preview may be unavailable.');
            }
        } catch (\Throwable) {
            io()->warning('PHP container is not running; skipping openapi.json export for local preview.');
        }
    }

    run([
        'docker', 'run', '--rm', '-it',
        '-e', 'NO_MKDOCS_2_WARNING=1',
        '--user', host_docker_user(),
        '-p', $port.':8000',
        '-v', $cwd.':/docs',
        '-w', '/docs',
        MKDOCS_IMAGE,
        'serve',
        '--dev-addr=0.0.0.0:8000',
    ]);
}
