<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpcs;

use MagoMigrate\Phpcs\Pattern;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PatternTest extends TestCase
{
    #[TestWith(['*/tests/*', '**/tests/**'])]
    #[TestWith(['/tests/', '**/tests/**'])]
    #[TestWith(['tests', '**/tests/**'])]
    #[TestWith(['*.blade.php', '**/*.blade.php'])]
    #[TestWith(['*\.blade\.php', '**/*.blade.php'])]
    #[TestWith(['src/Kernel.php', '**/src/Kernel.php'])]
    #[TestWith(['src/(A|B)\.php$', null])]
    #[TestWith(['*', null])]
    public function testToGlob(string $pattern, ?string $glob): void
    {
        self::assertSame($glob, Pattern::toGlob($pattern));
    }
}
