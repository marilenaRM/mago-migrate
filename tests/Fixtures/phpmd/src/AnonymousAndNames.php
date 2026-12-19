<?php

declare(strict_types=1);

namespace Fixtures;

use Fixtures\SameNamespace;
use Fixtures\Sub\Imported;

final class AnonymousAndNames
{
    public function names(): void
    {
        \Fixtures\Written::call();
        Relative::call();
        Imported::call();
        \DateTime::createFromFormat('Y', '1');
        namespace\Relative::call();
        SameNamespace::call();
    }

    public function anonymous(): object
    {
        return new class {
            public $first;
            public $second;
            public $third;

            public function go(int $id): void
            {
                \Fixtures\Written::call();
                $thisIsAVeryLongVariableNameIndeed = $id;
                if ($thisIsAVeryLongVariableNameIndeed > 0) {
                    exit(1);
                }
            }

            /** @return bool */
            public function getOk()
            {
                return true;
            }
        };
    }
}
