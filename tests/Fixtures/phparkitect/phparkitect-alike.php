<?php

declare(strict_types=1);

use Arkitect\ClassSet;
use Arkitect\CLI\Config;
use Arkitect\Expression\ForClasses\IsFinal;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use Arkitect\Rules\Rule;

// Two rules worded alike: phpArkitect's JSON does not say which one a violation breaks.
return static function (Config $config): void {
    $config->add(
        ClassSet::fromDir(__DIR__.'/src'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Infra'))
            ->should(new IsFinal())
            ->because('infrastructure is not extended'),
        Rule::allClasses()
            ->that(new ResideInOneOfTheseNamespaces('App\Ui'))
            ->should(new IsFinal())
            ->because('infrastructure is not extended'),
    );
};
