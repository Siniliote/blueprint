<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\PermissionCatalog;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionNodeProviderInterface;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final readonly class PermissionNodeUniquenessPass implements CompilerPassInterface
{
    public const string PROVIDER_TAG = 'app.permission_node_provider';
    public const string STRATEGY_TAG = 'app.permission_strategy';

    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(PermissionCatalog::class)) {
            $container->getDefinition(PermissionCatalog::class)
                ->setArgument('$providers', new TaggedIteratorArgument(self::PROVIDER_TAG));
        }

        if ($container->hasDefinition(RbacPermissionStrategy::class)) {
            $container->getDefinition(RbacPermissionStrategy::class)
                ->clearTag(self::STRATEGY_TAG)
                ->addTag(self::STRATEGY_TAG, ['priority' => 100]);
        }

        if ($container->hasDefinition(PermissionDecisionMaker::class)) {
            $container->getDefinition(PermissionDecisionMaker::class)
                ->setArgument('$strategies', new TaggedIteratorArgument(self::STRATEGY_TAG));
        }

        $providers = [];

        foreach (array_keys($container->findTaggedServiceIds(self::PROVIDER_TAG)) as $serviceId) {
            if (!$container->hasDefinition($serviceId)) {
                continue;
            }

            $class = $container->getDefinition($serviceId)->getClass() ?? $serviceId;
            if (!class_exists($class) || !is_subclass_of($class, PermissionNodeProviderInterface::class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || $reflection->isInterface()) {
                continue;
            }

            $constructor = $reflection->getConstructor();
            if (null !== $constructor && $constructor->getNumberOfRequiredParameters() > 0) {
                throw new \LogicException(sprintf('Permission node provider "%s" must not require constructor arguments so node uniqueness can be verified at compile time.', $class));
            }

            /** @var PermissionNodeProviderInterface $provider */
            $provider = $reflection->newInstance();
            $providers[] = $provider;
        }

        // Instantiating PermissionCatalog enforces global uniqueness of all permission node values at compile time.
        new PermissionCatalog($providers);
    }
}
