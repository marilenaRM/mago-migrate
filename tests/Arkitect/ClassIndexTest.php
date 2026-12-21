<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Arkitect;

use MagoMigrate\Arkitect\ClassIndex;
use PHPUnit\Framework\TestCase;

final class ClassIndexTest extends TestCase
{
    public function testAClassStartsAtItsFirstAttributeAsPhpParserCountsIt(): void
    {
        $file = (string) realpath(__DIR__.'/../Fixtures/phparkitect/src/Domain/Model/Order.php');
        $index = new ClassIndex([$file]);

        self::assertSame($file, $index->fileOf('\App\Domain\Model\ORDER'));
        // #[Column] on line 14, `final class Order` on 15, its brace on 16.
        self::assertSame(['name' => 'App\Domain\Model\Order', 'start' => 14, 'body' => 16, 'end' => 60], $index->classAt($file, 30));
        self::assertNull($index->classAt($file, 3));
        self::assertSame(['App\Domain\Model'], $index->classNamespaces());
    }

    public function testCodeOutsideANamespaceIsInTheGlobalOne(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mago-migrate-');
        try {
            file_put_contents($file, "<?php\nfinal class Plain {}\n\$x = new #[A] class {};\necho Plain::class;\nfunction f() {\n    class Inner {\n    }\n}\nclass Outer { public function m() {\n    if (!class_exists('Late')) { class Late {\n    } }\n} }\n");
            $index = new ClassIndex([$file]);

            self::assertSame([''], $index->namespaces());
            self::assertSame($file, $index->fileOf('Plain'));
            self::assertNull($index->classAt($file, 3));
            self::assertSame('Inner', $index->classAt($file, 7)['name'] ?? null);
            // The innermost class-like holding the line, though the outer one closes after it.
            self::assertSame('Late', $index->classAt($file, 11)['name'] ?? null);
            self::assertSame('Outer', $index->classAt($file, 12)['name'] ?? null);
        } finally {
            @unlink($file);
        }
    }
}
