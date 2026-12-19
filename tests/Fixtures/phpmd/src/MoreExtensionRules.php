<?php

declare(strict_types=1);

namespace Fixtures;

/**
 * Long, public and badly named on purpose.
 */
#[\Attribute]
final class Ab
{
    public const VERSION = 1;

    public static int $counter = 0;

    public int $first = 0;

    public int $second = 0;

    var $legacy;

    public int $thisIsAnExtremelyLongPropertyName = 0;

    public function __construct(public int $promoted = 0)
    {
    }

    public function run(array $items, object $service): int
    {
        $thisIsAVeryLongVariableNameIndeed = 1;
        $service->call($anotherVeryLongVariableNameHere = 2);
        for ($index = 0, $total = count($items); $index < count($items); $index++) {
            $thisIsAVeryLongVariableNameIndeed += count($items);
        }
        while (count($items) > 0 && sizeof($items) > 0 && \count($items) > 0) {
            array_pop($items);
        }
        do {
            array_pop($items);
        } while (count($items) > 0);
        foreach ($items as $item) {
            $thisIsAVeryLongVariableNameIndeed += $item;
        }

        return $thisIsAVeryLongVariableNameIndeed + $anotherVeryLongVariableNameHere + $this->promoted;
    }

    public function getEnabled(): bool
    {
        return true;
    }

    /** @return bool */
    public function getActive()
    {
        return true;
    }

    /**
     * @return boolean
     */
    public function _getFlag(int $value)
    {
        return $value > 0;
    }

    public static function go(): void
    {
    }

    function implicit(): void
    {
    }

    protected function hidden(): void
    {
    }
}

interface I
{
}

trait Tr
{
    public function x(): void
    {
    }
}

enum E
{
    case A;
}

final class ThisIsAVeryVeryVeryLongClassNameForTestingPurposes
{
}

function f(): void
{
    while (count([1]) > 1) {
    }
}
