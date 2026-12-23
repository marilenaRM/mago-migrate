<?php

declare(strict_types=1);

use Fixture\LoadedCommand;
use Symfony\Component\Console\Application;

require_once __DIR__.'/src/LoadedCommand.php';

$application = new Application();
$application->addCommands([new LoadedCommand()]);

return $application;
