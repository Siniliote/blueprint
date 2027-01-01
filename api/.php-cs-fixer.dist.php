<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'build', '.worktrees'])
    ->notPath([
        'config/bundles.php',
        'config/reference.php',
        'mate/extensions.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setCacheFile(__DIR__.'/var/cache/php-cs-fixer/.php-cs-fixer.cache')
    ->setRules([
        '@Symfony' => true,
    ])
    ->setFinder($finder)
;
