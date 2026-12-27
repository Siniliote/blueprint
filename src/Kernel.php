<?php

declare(strict_types=1);

namespace App;

use App\Shared\Application\Bus\Attribute\AsCommandHandler;
use App\Shared\Application\Bus\Attribute\AsEventListener;
use App\Shared\Application\Bus\Attribute\AsQueryHandler;
use App\Shared\Infrastructure\Security\PermissionNodeUniquenessPass;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new PermissionNodeUniquenessPass());
        $container->registerAttributeForAutoconfiguration(
            AsCommandHandler::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag('messenger.message_handler', ['bus' => 'command.bus']);
            },
        );

        $container->registerAttributeForAutoconfiguration(
            AsQueryHandler::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag('messenger.message_handler', ['bus' => 'query.bus']);
            },
        );

        $container->registerAttributeForAutoconfiguration(
            AsEventListener::class,
            static function (ChildDefinition $definition, AsEventListener $attribute): void {
                $tagAttributes = [
                    'bus' => 'event.bus',
                    'priority' => $attribute->priority,
                ];

                if (null !== $attribute->fromTransport) {
                    $tagAttributes['from_transport'] = $attribute->fromTransport;
                }

                $definition->addTag('messenger.message_handler', $tagAttributes);
            },
        );
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
