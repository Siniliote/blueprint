<?php

declare(strict_types=1);

use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\Extend;
use Arkitect\Expression\ForClasses\HaveNameMatching;
use Arkitect\Expression\ForClasses\IsFinal;
use Arkitect\Expression\ForClasses\IsInterface;
use Arkitect\Expression\ForClasses\IsNotAbstract;
use Arkitect\Expression\ForClasses\IsNotEnum;
use Arkitect\Expression\ForClasses\IsNotInterface;
use Arkitect\Expression\ForClasses\IsReadonly;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\Rule;

return static function (Config $config): void {
    $classSet = ClassSet::fromDir(__DIR__.'/src');

    $rules = [
        // 1. Domain layer must remain pure and isolated from outer layers and frameworks
        //    (pragmatic DDD: Doctrine ORM mapping attributes and Symfony Uid are allowed in Domain)
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain', 'App\*\Domain'))
            ->should(new NotDependsOnTheseNamespaces([
                'App\Application',
                'App\*\Application',
                'App\Infrastructure',
                'App\*\Infrastructure',
                'App\UserInterface',
                'App\*\UserInterface',
                'App\Presentation',
                'App\*\Presentation',
                'App\Controller',
                'App\*\Controller',
                'Symfony',
                'Doctrine',
            ], exclude: [
                'Doctrine\ORM\Mapping',
                'Symfony\Component\Uid',
            ]))
            ->because('the Domain layer must be pure and independent from Application, Infrastructure, UI, Symfony, and Doctrine runtime'),

        // 2. Application layer must not depend on Infrastructure, UI, HTTP, or Doctrine internals
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Application', 'App\*\Application'))
            ->should(new NotDependsOnTheseNamespaces([
                'App\Infrastructure',
                'App\*\Infrastructure',
                'App\UserInterface',
                'App\*\UserInterface',
                'App\Presentation',
                'App\*\Presentation',
                'App\Controller',
                'App\*\Controller',
                'Doctrine\ORM',
                'Doctrine\DBAL',
                'Symfony\Component\HttpFoundation',
                'Symfony\Component\HttpKernel',
                'Symfony\Bundle\FrameworkBundle\Controller',
                'Symfony\Component\Messenger',
                'Symfony\Component\Validator',
                'Symfony\Component\DependencyInjection',
            ]))
            ->because('the Application layer must orchestrate use cases through Domain ports without depending on Infrastructure, UI, HTTP, Messenger, Validator, DI, or ORM internals'),

        // 3. UserInterface / Presentation layer must go through Application, not Infrastructure, Doctrine, or Domain repositories
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\UserInterface', 'App\*\UserInterface', 'App\Presentation', 'App\*\Presentation'))
            ->should(new NotDependsOnTheseNamespaces([
                'App\Infrastructure',
                'App\*\Infrastructure',
                'App\Domain\Repository',
                'App\*\Domain\Repository',
                'Doctrine\ORM',
                'Doctrine\DBAL',
            ]))
            ->because('the UserInterface layer must delegate to Application/CQRS rather than coupling directly to Infrastructure, Doctrine, or Domain repositories'),

        // 4. Domain repositories are ports and must be interfaces
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain\Repository', 'App\*\Domain\Repository'))
            ->andThat(new HaveNameMatching('*Repository'))
            ->should(new IsInterface())
            ->because('Domain repositories define ports and must be interfaces implemented in Infrastructure'),

        // 5. Domain Value Objects and Domain Events must be immutable (readonly, and final when concrete)
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain\ValueObject', 'App\*\Domain\ValueObject', 'App\Domain\Event', 'App\*\Domain\Event'))
            ->andThat(new IsNotInterface())
            ->andThat(new IsNotEnum())
            ->should(new IsReadonly())
            ->because('Domain Value Objects and Domain Events must be immutable'),

        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain\ValueObject', 'App\*\Domain\ValueObject', 'App\Domain\Event', 'App\*\Domain\Event'))
            ->andThat(new IsNotAbstract())
            ->andThat(new IsNotInterface())
            ->should(new IsFinal())
            ->because('concrete Domain Value Objects and Domain Events must be final'),

        // 6. Controllers must reside in the UserInterface / Presentation layer and be final
        Rule::allClasses()
            ->that(new HaveNameMatching('*Controller'))
            ->should(new ResideInOneOfTheseNamespaces('App\UserInterface', 'App\*\UserInterface', 'App\Presentation', 'App\*\Presentation', 'App\Controller'))
            ->because('HTTP controllers belong to the UserInterface layer'),

        Rule::allClasses()
            ->that(new HaveNameMatching('*Controller'))
            ->andThat(new IsNotAbstract())
            ->andThat(new IsNotInterface())
            ->should(new IsFinal())
            ->because('concrete HTTP controllers must be final'),

        // 6b. Application handlers must be final and readonly
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Application', 'App\*\Application'))
            ->andThat(new HaveNameMatching('*Handler'))
            ->andThat(new IsNotAbstract())
            ->andThat(new IsNotInterface())
            ->should(new IsFinal())
            ->because('concrete Application handlers must be final'),

        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Application', 'App\*\Application'))
            ->andThat(new HaveNameMatching('*Handler'))
            ->andThat(new IsNotAbstract())
            ->andThat(new IsNotInterface())
            ->should(new IsReadonly())
            ->because('concrete Application handlers must be stateless and readonly'),

        // 7. Console commands must reside in UserInterface or Infrastructure
        Rule::allClasses()
            ->that(new Extend('Symfony\Component\Console\Command\Command'))
            ->should(new ResideInOneOfTheseNamespaces('App\UserInterface', 'App\*\UserInterface', 'App\Infrastructure', 'App\*\Infrastructure'))
            ->because('CLI commands are entry points belonging to UserInterface or Infrastructure'),

        // 8. Shared utility must remain dependency-free (no app layers, frameworks, or PSR interfaces)
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Shared\Utility'))
            ->should(new NotDependsOnTheseNamespaces([
                'App\Shared\Domain',
                'App\Shared\Application',
                'App\Shared\Infrastructure',
                'App\Shared\UserInterface',
                'App\Shared\Problem',
                'Symfony',
                'Doctrine',
                'Psr',
            ]))
            ->because('Shared utilities must be pure, self-contained PHP building blocks'),

        // 9. Shared Problem types must stay decoupled from HTTP, Doctrine, and outer layers
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Shared\Problem'))
            ->should(new NotDependsOnTheseNamespaces([
                'App\Infrastructure',
                'App\*\Infrastructure',
                'App\UserInterface',
                'App\*\UserInterface',
                'Doctrine',
                'Symfony\Component\HttpFoundation',
                'Symfony\Component\HttpKernel',
            ]))
            ->because('Shared Problem value objects and catalog contracts must not depend on HTTP or persistence details'),
        // 10. Listing contracts and Doctrine FluentQueryBuilder subclasses boundaries
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain\Listing', 'App\*\Domain\Listing'))
            ->andThat(new HaveNameMatching('*ListProvider*'))
            ->should(new IsInterface())
            ->because('Domain list providers define ports and must be interfaces implemented in Infrastructure'),

        Rule::allClasses()
            ->that(new Extend('App\Shared\Infrastructure\Persistence\Doctrine\FluentQueryBuilder'))
            ->should(new ResideInOneOfTheseNamespaces('App\*\Infrastructure\Persistence\Doctrine\Listing'))
            ->because('FluentQueryBuilder subclasses belong to Infrastructure\Persistence\Doctrine\Listing'),

        Rule::allClasses()
            ->that(new Extend('App\Shared\Infrastructure\Persistence\Doctrine\FluentQueryBuilder'))
            ->should(new IsFinal())
            ->because('concrete QueryBuilder subclasses must be final'),
    ];

    // 11. Dynamic Bounded Context isolation:
    //     - App\Shared must not depend on any Bounded Context
    //     - Each Bounded Context must not depend on any other Bounded Context
    $nonContextDirs = ['Shared', 'Migrations', 'DataFixtures'];
    $boundedContexts = [];
    foreach (new DirectoryIterator(__DIR__.'/src') as $entry) {
        if ($entry->isDot() || !$entry->isDir()) {
            continue;
        }
        $name = $entry->getFilename();
        if (!in_array($name, $nonContextDirs, true)) {
            $boundedContexts[] = 'App\\'.$name;
        }
    }

    if ([] !== $boundedContexts) {
        $rules[] = Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Shared'))
            ->should(new NotDependsOnTheseNamespaces($boundedContexts))
            ->because('the Shared kernel must remain independent from specific Bounded Contexts');

        foreach ($boundedContexts as $context) {
            $otherContexts = array_values(array_filter(
                $boundedContexts,
                static fn (string $other): bool => $other !== $context,
            ));

            if ([] !== $otherContexts) {
                $rules[] = Rule::allClasses()
                    ->that(new ResideInOneOfTheseNamespaces($context))
                    ->should(new NotDependsOnTheseNamespaces($otherContexts))
                    ->because(sprintf('Bounded Context %s must not couple directly to other Bounded Contexts', $context));
            }
        }
    }

    $config->add($classSet, ...$rules);
};
