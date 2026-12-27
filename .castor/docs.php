<?php

declare(strict_types=1);

namespace docs;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\io;
use function Castor\run;

const MARKDOWNLINT_IMAGE = 'davidanson/markdownlint-cli2';
const LYCHEE_IMAGE = 'lycheeverse/lychee';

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

#[AsTask(description: 'Lint Markdown documentation files using markdownlint-cli2 in Docker', aliases: ['docs-lint'])]
function lint(): void
{
    io()->section('Linting Markdown documentation');

    $cwd = context()->workingDirectory;

    run([
        'docker', 'run', '--rm',
        '-v', $cwd.':/workdir:ro',
        '-w', '/workdir',
        MARKDOWNLINT_IMAGE,
        'docs/**/*.md',
        'README.md',
        'AGENTS.md',
        'PROJECT.md',
        'CONTEXT.md',
        'ISSUE.md',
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
