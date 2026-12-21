<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\PhpstanRunner;
use PHPUnit\Framework\TestCase;

final class PhpstanRunnerTest extends TestCase
{
    public function testReadsTraitErrorsAsTheTraitFile(): void
    {
        $findings = PhpstanRunner::read((string) json_encode(['files' => [
            '/gone/Trait.php (in context of class App\Order)' => ['messages' => [['message' => 'In a trait.', 'line' => 7, 'identifier' => 'fixture.a']]],
            '/gone/Plain.php' => ['messages' => [['message' => 'No identifier.', 'line' => 3]]],
        ], 'errors' => []]));

        self::assertSame(
            [['/gone/Trait.php', 7, 'fixture.a', 'In a trait.'], ['/gone/Plain.php', 3, '', 'No identifier.']],
            array_map(static fn ($finding): array => [$finding->file, $finding->line, $finding->check, $finding->message], $findings),
        );
    }
}
