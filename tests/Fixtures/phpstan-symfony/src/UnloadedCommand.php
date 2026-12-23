<?php

declare(strict_types=1);

namespace Fixture;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class UnloadedCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('unloaded');
        $this->addArgument('file', InputArgument::REQUIRED);
        $this->addArgument('names', InputArgument::IS_ARRAY, '', 'x');
        $this->addArgument('ratio', InputArgument::OPTIONAL, '', 1.5);
        $this->addOption('force', null, InputOption::VALUE_NONE, '', true);
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, '', 1.5);
        $this->addOption('ids', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, '', 'a');
        $this->addOption('nums', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, '', [1]);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $input->getArgument('file');
        $input->getArgument('missing');
        $input->getOption('force');
        $input->getOption('missing');

        return 0;
    }
}
