<?php

declare(strict_types=1);

use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\Extend;
use Arkitect\Expression\ForClasses\HaveNameMatching;
use Arkitect\Expression\ForClasses\IsFinal;
use Arkitect\Expression\ForClasses\IsInterface;
use Arkitect\Expression\ForClasses\IsNotAbstract;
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
            ]))
            ->because('the Application layer must orchestrate use cases through Domain ports without depending on Infrastructure, UI, HTTP, or ORM internals'),

        // 3. UserInterface / Presentation layer must go through Application, not Infrastructure or Doctrine
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\UserInterface', 'App\*\UserInterface', 'App\Presentation', 'App\*\Presentation'))
            ->should(new NotDependsOnTheseNamespaces([
                'App\Infrastructure',
                'App\*\Infrastructure',
                'Doctrine\ORM',
                'Doctrine\DBAL',
            ]))
            ->because('the UserInterface layer must delegate to Application/Domain rather than coupling directly to Infrastructure or Doctrine'),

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
            ->should(new IsReadonly())
            ->because('Domain Value Objects and Domain Events must be immutable'),

        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain\ValueObject', 'App\*\Domain\ValueObject', 'App\Domain\Event', 'App\*\Domain\Event'))
            ->andThat(new IsNotAbstract())
            ->andThat(new IsNotInterface())
            ->should(new IsFinal())
            ->because('concrete Domain Value Objects and Domain Events must be final'),

        // 6. Controllers must reside in the UserInterface / Presentation layer
        Rule::allClasses()
            ->that(new HaveNameMatching('*Controller'))
            ->should(new ResideInOneOfTheseNamespaces('App\UserInterface', 'App\*\UserInterface', 'App\Presentation', 'App\*\Presentation', 'App\Controller'))
            ->because('HTTP controllers belong to the UserInterface layer'),

        // 7. Console commands must reside in UserInterface or Infrastructure
        Rule::allClasses()
            ->that(new Extend('Symfony\Component\Console\Command\Command'))
            ->should(new ResideInOneOfTheseNamespaces('App\UserInterface', 'App\*\UserInterface', 'App\Infrastructure', 'App\*\Infrastructure'))
            ->because('CLI commands are entry points belonging to UserInterface or Infrastructure'),

        // 8. Shared kernel must not depend on any specific Bounded Context
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Shared'))
            ->should(new NotDependsOnTheseNamespaces(['App\User']))
            ->because('the Shared kernel must remain independent from specific Bounded Contexts'),
    ];

    $config->add($classSet, ...$rules);
};
