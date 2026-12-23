<?php

declare(strict_types=1);

namespace Fixture;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class LoadedCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('loaded');
        $this->addArgument('a');
        $this->addOption('b');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $input->getArgument('a');
        $input->getArgument('nope');
        $input->getOption('b');
        $input->getOption('nope');

        return 0;
    }
}
