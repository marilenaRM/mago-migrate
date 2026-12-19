<?php

namespace Fixtures\Coupling\North;

use Fixtures\Coupling\Model\Train;

/**
 * Each namespace has its own imports: the `Train` of the docblock is the one imported here, already
 * counted from the code. Six types.
 */
final class Station
{
    /**
     * @return Train
     *
     * @throws Model\Delay
     */
    public function next(Platform $one, Track $two, Signal $three, Clock $four, Train $five)
    {
        return null;
    }
}

namespace Fixtures\Coupling\South;

use Fixtures\Coupling\Model\Wagon as Train;

final class Depot
{
    /** @throws Train */
    public function park(Siding $one, Shed $two, Crane $three, Lamp $four, Gate $five): void
    {
    }
}
