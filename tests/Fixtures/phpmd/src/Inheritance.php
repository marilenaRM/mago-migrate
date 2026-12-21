<?php

namespace Fixtures\Inheritance;

/** Three children: Car, Truck and Bike. Not SportsCar, a grandchild, nor the anonymous class. */
abstract class Vehicle
{
    public function spare(): Vehicle
    {
        return new class () extends Vehicle {
        };
    }
}

class Car extends Vehicle
{
}

class SportsCar extends Car
{
}

/** Three parents: SportsCar, Car and Vehicle. */
final class RaceCar extends SportsCar
{
}

final class Truck extends Vehicle
{
}

final class Bike extends Vehicle
{
}

/** Two parents: a built-in parent counts twice and ends the chain. */
class Failure extends \RuntimeException
{
}

/** Three parents: Failure, then the built-in RuntimeException counted twice. */
final class Breakdown extends Failure
{
}

interface Drivable
{
}

/** An interface is neither a parent nor a child. */
final class Cart implements Drivable
{
}
