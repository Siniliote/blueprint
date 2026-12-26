<?php

declare(strict_types=1);

// User's service configuration file
// This file is loaded into the Symfony DI container

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->parameters()
        // The command your coding agent must use to run Mate. It is materialized into the
        // generated agent instructions, so a container prefix ends up where the agent reads it.
        ->set('mate.invocation', 'castor mate')

        // The PHP version this project runs on. Mate refuses to start under a different
        // major.minor, because it would then report on a runtime that is not your application's
        // and extensions may behave differently. Set to null to disable the check.
        ->set('mate.php_version', '8.5')
    ;

    $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->bind('$rootDir', '%mate.root_dir%')

        ->load('Mate\\Service\\', __DIR__.'/src/Service/')

        ->load('Mate\\Capability\\', __DIR__.'/src/Capability/')
            ->public()
    ;
};
