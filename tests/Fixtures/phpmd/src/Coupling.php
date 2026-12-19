<?php

namespace Fixtures\Coupling;

use Fixtures\Coupling\Model\Order as PlacedOrder;

interface Shipping
{
}

interface Tracked extends Shipping
{
}

class BaseCarrier implements Tracked
{
}

/**
 * Eight types: Parcel, Box, PlacedOrder, ExpressCarrier, LabelPrinter, Customs, Invoice and the built-in
 * Countable it implements. Its parent and the project interfaces above it are not counted, nor are
 * functions, constants, attributes or default values.
 */
#[Tagged(Ignored::class)]
final class Carrier extends BaseCarrier implements \Countable
{
    /** @var Invoice|null */
    private $invoice;

    private ?Parcel $parcel = null;

    private string $mode = Ignored::MODE;

    public function ship(Parcel $parcel, Box|PlacedOrder $box): BaseCarrier
    {
        if ($box instanceof Shipping || $box instanceof Tracked) {
            return new ExpressCarrier();
        }

        return LabelPrinter::print(\count([PHP_EOL]), strlen('x'));
    }

    /**
     * @return int|Customs
     *
     * @throws \Countable
     */
    public function count(): int
    {
        return \count([]);
    }
}

final class ExpressCarrier extends BaseCarrier
{
    /**
     * Six types: `mixed` reads as a class of the namespace, and the docblock's unqualified `Lost` is not
     * the `Lost` of the code. The interface its parent implements is not counted.
     *
     * @throws Lost
     */
    public function route(mixed $route, Tracked $tracked, Truck|Van $vehicle): Driver
    {
        try {
            return Driver::from($route);
        } catch (Lost) {
            return new Driver();
        }
    }
}

/**
 * Five types: a nullable native return class hides the docblock's, a union does not. A function's
 * first-class callable is not a class, a static method's is.
 */
final class Dispatcher
{
    /** @return Ignored|null */
    public function find(): ?Route
    {
        return null;
    }

    /** @return Schedule */
    public function plan(): Route|Path
    {
        array_map(trim(...), []);

        return array_map(Mapper::map(...), []);
    }

    public function stop(Halt $halt): void
    {
    }
}
