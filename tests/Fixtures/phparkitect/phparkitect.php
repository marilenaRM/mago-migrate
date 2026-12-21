<?php

declare(strict_types=1);

use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\DependsOnlyOnTheseNamespaces;
use Arkitect\Expression\ForClasses\Extend;
use Arkitect\Expression\ForClasses\HaveAttribute;
use Arkitect\Expression\ForClasses\HaveNameMatching;
use Arkitect\Expression\ForClasses\Implement;
use Arkitect\Expression\ForClasses\IsFinal;
use Arkitect\Expression\ForClasses\IsNotInterface;
use Arkitect\Expression\ForClasses\IsReadonly;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotHaveDependencyOutsideNamespace;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\Rule;

return static function (Config $config): void {
    $classSet = ClassSet::fromDir(__DIR__.'/src')->excludePath('Generated');

    $config->add(
        $classSet,
        // 1. guard restrictions, the plugin for docblocks, instanceof, catch and typed constants
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain'))
            ->should(new NotDependsOnTheseNamespaces(['App\Infra', 'App\Ui']))
            ->because('the domain stays pure'),
        // 2. perimeter rules, one per namespace: a class may use its own
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain\Service'))
            ->should(new DependsOnlyOnTheseNamespaces(['App\Domain\Model', 'Psr\Log']))
            ->because('services only use the model'),
        // 3. a perimeter rule
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Application'))
            ->should(new NotHaveDependencyOutsideNamespace('App', ['Psr\Log']))
            ->because('the application uses the app and a logger'),
        // 4. an exclusion inside what is denied: the plugin
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Ui'))
            ->should(new NotDependsOnTheseNamespaces(['App\Infra'], ['App\Infra\Shared']))
            ->because('the UI goes through the application'),
        // 5. a wildcard selector: the plugin
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\*\Controller'))
            ->should(new HaveNameMatching('*Controller'))
            ->because('controllers are named so'),
        // 6. structure: the plugin
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Ui\Controller'))
            ->should(new Extend('App\Ui\AbstractController'))
            ->andShould(new HaveAttribute('App\Ui\Route'))
            ->because('controllers are routed'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Domain\Model'))
            ->andThat(new IsNotInterface())
            ->should(new IsFinal())
            ->because('the model is closed'),
        Rule::allClasses()
            ->except('App\Application\Command\Legacy*')
            ->that(new ResideInOneOfTheseNamespaces('App\Application\Command'))
            ->should(new IsReadonly())
            ->because('commands are values'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Infra\Repository'))
            ->should(new Implement('App\Domain\Model\OrderRepository'))
            ->because('repositories implement the model\'s interface'),
        Rule::allClasses()
            ->that(new HaveNameMatching('*Handler'))
            ->should(new ResideInOneOfTheseNamespaces('App\Application\Handler'))
            ->because('handlers live together'),
    );
};
