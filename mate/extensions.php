<?php

// This file is managed by Mate - use `discover` or `skills:*` commands
// over manual editing. Only changes to `mode` or `enabled` are kept,
// every other key is overwritten by Mate.

return [
    'symfony/ai-mate' => [
        'enabled' => true,
        'skills' => [
            'php-environment-check' => [
                'enabled' => true,
                'mode' => 'override',
                'state' => 'override',
                'source' => 'mate/skills/php-environment-check',
                'source_hash' => 'sha256:cf1d307922e12f3e04f6f2f27ec909bfd642cd6371495133b54e4e37664338f7',
                'hash' => 'sha256:c30349dec47f893f3b261a3fb4f3e0c3e466c944f5e78a2688a97d76e3c25c40',
                'targets' => [
                    '.agents/skills/mate-php-environment-check',
                    '.claude/skills/mate-php-environment-check',
                ],
            ],
            'system-information' => [
                'enabled' => true,
                'mode' => 'override',
                'state' => 'override',
                'source' => 'mate/skills/system-information',
                'source_hash' => 'sha256:586da2a33cd9a61e71ebb1ca2e1b74a6f88ba19d2a9e71363efaf8830ceea2ac',
                'hash' => 'sha256:646d3ffae494c1764ee0cb2dd824eff19560dccfe8072b80cfd78f53bca28f04',
                'targets' => [
                    '.agents/skills/mate-system-information',
                    '.claude/skills/mate-system-information',
                ],
            ],
        ],
    ],
    'symfony/ai-monolog-mate-extension' => [
        'enabled' => true,
        'skills' => [
            'symfony-log-investigation' => [
                'enabled' => true,
                'mode' => 'override',
                'state' => 'override',
                'source' => 'mate/skills/symfony-log-investigation',
                'source_hash' => 'sha256:97403b6b42e13dba844189aabb74aa85cae8882f1f456f9b92c5c1671659658d',
                'hash' => 'sha256:135408553a113f19a87d72f20e1acfb2cc9de8081e5985ae13fbfcdd5cc1f4fb',
                'targets' => [
                    '.agents/skills/mate-symfony-log-investigation',
                    '.claude/skills/mate-symfony-log-investigation',
                ],
            ],
        ],
    ],
    'symfony/ai-symfony-mate-extension' => [
        'enabled' => true,
        'skills' => [
            'symfony-dotenv-diagnostics' => [
                'enabled' => true,
                'mode' => 'override',
                'state' => 'override',
                'source' => 'mate/skills/symfony-dotenv-diagnostics',
                'source_hash' => 'sha256:bb52ed1b83498b31db2a04994fa60eac3665c84f5470459ffe66dd0db613a3b2',
                'hash' => 'sha256:b29f7f5778f73192524bcde135c2044944273e1bab6fb4ba277c2bcd282b72cc',
                'targets' => [
                    '.agents/skills/mate-symfony-dotenv-diagnostics',
                    '.claude/skills/mate-symfony-dotenv-diagnostics',
                ],
            ],
            'symfony-profiler-debugging' => [
                'enabled' => true,
                'mode' => 'override',
                'state' => 'override',
                'source' => 'mate/skills/symfony-profiler-debugging',
                'source_hash' => 'sha256:a91cc0dd2c2cefd3da23c3e78fba98af7da05ae069ae3efba956a5b121e613d6',
                'hash' => 'sha256:c53c7fa5029a3e8e58573fee53ad44531d9649bc04b00d68f90fe436c323acab',
                'targets' => [
                    '.agents/skills/mate-symfony-profiler-debugging',
                    '.claude/skills/mate-symfony-profiler-debugging',
                ],
            ],
            'symfony-request-triage' => [
                'enabled' => true,
                'mode' => 'override',
                'state' => 'override',
                'source' => 'mate/skills/symfony-request-triage',
                'source_hash' => 'sha256:29e81a1676cb85efa047f6c3e37b3bc8577ec62f2691a0027936c3a1dc0d9272',
                'hash' => 'sha256:4325e4ee50ae11a1b2a731ba84547b904f0d3250a15da54593b295af7d023db1',
                'targets' => [
                    '.agents/skills/mate-symfony-request-triage',
                    '.claude/skills/mate-symfony-request-triage',
                ],
            ],
            'symfony-service-inspection' => [
                'enabled' => true,
                'mode' => 'override',
                'state' => 'override',
                'source' => 'mate/skills/symfony-service-inspection',
                'source_hash' => 'sha256:67cca6cad78a256cdac6905f06595966bb5e8fdce5ac66fe99eecbaf1ba3407a',
                'hash' => 'sha256:3f095138630b097c4d59a6e84cdf4b60af9f880cd8aaaf5393c58fc137864283',
                'targets' => [
                    '.agents/skills/mate-symfony-service-inspection',
                    '.claude/skills/mate-symfony-service-inspection',
                ],
            ],
        ],
    ],
];
