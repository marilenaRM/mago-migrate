<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Service\Attribute\Required;
use Twig\Attribute\AsTwigFilter;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

#[ORM\Entity(repositoryClass: Orders::class)]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column]
    private int $id;

    #[ORM\Column(enumType: State::class)]
    private State $state;

    private int $notMapped;

    #[ORM\PrePersist]
    public function stamp(): void
    {
    }

    public function forgotten(): int
    {
        return $this->id;
    }
}

enum State: string
{
    case Open = 'open';
    case Closed = 'closed';
}

/** @extends EntityRepository<Order> */
class Orders extends EntityRepository
{
    public function findOpen(): void
    {
    }
}

final class Subscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['a' => 'onA', 'b' => ['onB', 10], 'c' => [['onC', 1], ['onD']]];
    }

    public function onA(): void
    {
    }

    public function onB(): void
    {
    }

    public function onC(): void
    {
    }

    public function onD(): void
    {
    }

    public function onE(): void
    {
    }

    public function onKernelRequest(): void
    {
    }
}

#[AsCommand('shop:sync')]
final class Sync extends Command
{
    public function __construct()
    {
        parent::__construct();
    }

    protected function execute($input, $output): int
    {
        return 0;
    }

    #[Required]
    public function setClock(): void
    {
    }

    public function setNothing(): void
    {
    }
}

final class Filters extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('total', [$this, 'total']), new TwigFunction('tax', [Tax::class, 'tax'])];
    }

    public function total(): int
    {
        return 0;
    }

    #[AsTwigFilter('euros')]
    public function euros(): string
    {
        return '';
    }

    public function dollars(): string
    {
        return '';
    }
}

final class Tax
{
    public function tax(): int
    {
        return 20;
    }
}

final class Page
{
    public string $title = 'Shop';

    private string $hidden = '';

    public function line(): Line
    {
        return new Line();
    }
}

final class Line
{
    public function text(): string
    {
        return '';
    }

    public static function make(): void
    {
    }
}

function show(Environment $twig): void
{
    $twig->render('page.html.twig', ['page' => new Page()]);
}
