<?php

declare(strict_types=1);

namespace Fixtures;

final class LoopsAndDocs {
    public function run(array $items, $g): void {
        $f = function () use ($items) {
            while (count($items) > 0) {}
        };
        $o = new class {
            public function x(array $items): void { while (count($items) > 0) {} }
        };
        while ($g(count($items)) > 5) {}
        for ($sep = ';', $i = 0; $i < count($items); $i++) {}
    }
    /** @return bool */
    // note
    public function getA() { return true; }
    /** @return bool */
    #[\Deprecated]
    public function getB() { return true; }
}
