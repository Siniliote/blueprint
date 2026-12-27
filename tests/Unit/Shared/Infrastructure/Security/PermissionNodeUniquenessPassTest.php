<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Security;

use App\Shared\Domain\Security\PermissionCatalog;
use App\Shared\Domain\Security\PermissionDecisionMaker;
use App\Shared\Domain\Security\PermissionNodeProviderInterface;
use App\Shared\Domain\Security\RbacPermissionStrategy;
use App\Shared\Infrastructure\Security\PermissionNodeUniquenessPass;
use App\Tests\Unit\Shared\Domain\Security\Fixture\BlankPermissionNodeProvider;
use App\Tests\Unit\Shared\Domain\Security\Fixture\ConflictingPermissionNodeProvider;
use App\Tests\Unit\Shared\Domain\Security\Fixture\ExtraPermissionNodeProvider;
use App\Tests\Unit\Shared\Domain\Security\Fixture\ParameterizedPermissionNodeProvider;
use App\Tests\Unit\Shared\Domain\Security\Fixture\TestPermissionNodeProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

final class PermissionNodeUniquenessPassTest extends TestCase
{
    public function testProcessWiresTaggedIteratorsAndAcceptsUniqueProviders(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(PermissionCatalog::class, new Definition(PermissionCatalog::class));
        $container->setDefinition(PermissionDecisionMaker::class, new Definition(PermissionDecisionMaker::class));
        $container->setDefinition(RbacPermissionStrategy::class, new Definition(RbacPermissionStrategy::class))
            ->addTag(PermissionNodeUniquenessPass::STRATEGY_TAG);

        $container->setDefinition(TestPermissionNodeProvider::class, new Definition(TestPermissionNodeProvider::class))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);
        $container->setDefinition(ExtraPermissionNodeProvider::class, new Definition(ExtraPermissionNodeProvider::class))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);

        $pass = new PermissionNodeUniquenessPass();
        $pass->process($container);

        $catalogArg = $container->getDefinition(PermissionCatalog::class)->getArgument('$providers');
        self::assertInstanceOf(TaggedIteratorArgument::class, $catalogArg);
        self::assertSame(PermissionNodeUniquenessPass::PROVIDER_TAG, $catalogArg->getTag());

        $makerArg = $container->getDefinition(PermissionDecisionMaker::class)->getArgument('$strategies');
        self::assertInstanceOf(TaggedIteratorArgument::class, $makerArg);
        self::assertSame(PermissionNodeUniquenessPass::STRATEGY_TAG, $makerArg->getTag());

        self::assertSame(
            [['priority' => 100]],
            $container->getDefinition(RbacPermissionStrategy::class)->getTag(PermissionNodeUniquenessPass::STRATEGY_TAG),
        );
    }

    public function testProcessRejectsNodeValueCollisionAtContainerBuild(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(TestPermissionNodeProvider::class, new Definition(TestPermissionNodeProvider::class))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);
        $container->setDefinition(ConflictingPermissionNodeProvider::class, new Definition(ConflictingPermissionNodeProvider::class))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);

        $pass = new PermissionNodeUniquenessPass();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Duplicate permission node value "order"');

        $pass->process($container);
    }

    public function testProcessRejectsBlankNodeValueAtContainerBuild(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(BlankPermissionNodeProvider::class, new Definition(BlankPermissionNodeProvider::class))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);

        $pass = new PermissionNodeUniquenessPass();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot have an empty value.');

        $pass->process($container);
    }

    public function testProcessSkipsNonInstantiableTaggedDefinitions(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('app.invalid_provider', new Definition('NonExistentClassName'))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);
        $container->setDefinition('app.interface_provider', new Definition(PermissionNodeProviderInterface::class))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);
        $container->setDefinition(TestPermissionNodeProvider::class, new Definition(TestPermissionNodeProvider::class))
            ->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);

        $pass = new PermissionNodeUniquenessPass();
        $pass->process($container);

        self::addToAssertionCount(1);
    }

    public function testProcessRejectsProviderWithRequiredConstructorArguments(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(
            ParameterizedPermissionNodeProvider::class,
            new Definition(ParameterizedPermissionNodeProvider::class, ['dep']),
        )->addTag(PermissionNodeUniquenessPass::PROVIDER_TAG);

        $pass = new PermissionNodeUniquenessPass();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('must not require constructor arguments');

        $pass->process($container);
    }
}
