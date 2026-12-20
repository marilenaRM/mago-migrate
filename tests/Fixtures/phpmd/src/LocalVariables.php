<?php

namespace Fixtures\LocalVariables;

function assignedOnly($parameter)
{
    $once = 1;
    $twice = 1;
    $twice = 2;
    $used = 1;

    return $used + $parameter;
}

final class LocalVariables
{
    private static $shared;
    private $property;

    public function occurrences(array $items, $parameter)
    {
        $indexed = [];
        $indexed['k'] = 1;
        $appended = [];
        $appended[] = 1;
        $compound = 1;
        $compound += 2;
        [$listed, $listedToo] = $items;
        foreach ($items as $key => $value) {
        }
        foreach ($items as &$byReference) {
        }
        foreach ($undefinedSource as $echoed) {
            echo $echoed;
        }
        try {
        } catch (\Exception $exception) {
        } catch (\Error $error) {
        }
        $braced = 'x';
        $dollarBraced = 'y';
        echo "{$braced} ${dollarBraced}";
        $captured = 1;
        $closure = function ($unusedParameter, $usedParameter) use ($captured) {
            $inner = 1;

            return $usedParameter;
        };
        $arrow = fn () => $parameter;
        $packed = 1;
        $result = compact('packed', 'unknown');
        self::$shared = 1;
        static::$shared = 2;
        $this->property = 1;
        $object = new \stdClass();
        $name = 'a';
        echo $object->$name;
        preg_match('/a/', 'a', $matches);
        $_SESSION['y'] = 1;
        $self = $self ?? 1;
        global $global;
        static $static;
        $static = 2;
        $first = $second = 1;
        $read = 1;
        $copy = $read;
        $unset = 1;
        unset($unset);
        $counter = 0;
        $counter++;
        $coalesced = 1;
        $coalesced ??= 2;
        $referenced = 1;
        $referenced = &$items;
        $anonymous = new class () {
            private $hidden = 1;

            public function inner($innerParameter)
            {
                $anonymousLocal = 1;

                return $this->hidden;
            }
        };

        return [$result, $closure, $arrow, $anonymous];
    }

    public function nested()
    {
        function nestedFunction()
        {
            $nestedLocal = 1;
        }
    }

    // PDepend reads these static properties as calls named by a local variable.
    public function instantiated()
    {
        return new self::$shared();
    }

    public function notInstantiated()
    {
        return new self::$shared;
    }

    public function indexedCall()
    {
        return self::$shared->get()[0];
    }

    public function chainedCall()
    {
        return self::$shared->get()->other()[0];
    }

    public function calledIndex()
    {
        return self::$shared[0]();
    }

    public function called()
    {
        return self::$shared();
    }
}
