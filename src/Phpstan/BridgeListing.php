<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Parity\ProcessRunner;

/**
 * What mago-phpstan-bridge makes of a PHPStan configuration: the paths PHPStan analyses, the
 * rules the bridge runs inside Mago and those it leaves out. Read from the bridge's worker,
 * which boots PHPStan's container as PHPStan's CLI does.
 */
final readonly class BridgeListing
{
    /**
     * @param list<string>                $paths   absolute
     * @param int|string|null             $level   PHPStan's configured level, whose rules its CLI adds
     * @param list<string>                $bridged rule classes
     * @param array<string, string>       $skipped rule class => why the bridge leaves it out
     */
    public function __construct(
        public array $paths,
        public int|string|null $level,
        public array $bridged,
        public array $skipped,
    ) {
    }

    /**
     * @param string $worker    the bridge's worker.php
     * @param string $config    the PHPStan configuration, absolute
     * @param string $workspace the project root, where PHPStan's CLI would run
     */
    public static function read(string $worker, string $config, string $workspace, ProcessRunner $process = new ProcessRunner()): self
    {
        $output = $process->run([\PHP_BINARY, $worker, '--list'], $workspace, environment: ['MAGO_PHPSTAN_CONFIG' => $config]);

        /** @var array{paths: list<string>, level: int|string|null, bridged: list<string>, skipped: array<string, string>} $listing */
        $listing = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        return new self($listing['paths'], $listing['level'], $listing['bridged'], $listing['skipped']);
    }
}
