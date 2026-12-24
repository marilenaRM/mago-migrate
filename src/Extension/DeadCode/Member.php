<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\SourceLocation;

final readonly class Member
{
    /**
     * @param string $class lowercase
     * @param string $name  as Mago names it: lowercase for a method, with its `$` for a property
     */
    public function __construct(
        public MemberKind $kind,
        public string $class,
        public string $name,
        public string $label,
        public SourceLocation $location,
    ) {
    }

    public function key(): string
    {
        return self::keyOf($this->kind, $this->class, $this->name);
    }

    public static function keyOf(MemberKind $kind, string $class, string $name): string
    {
        return $kind->value.' '.$class.'::'.$name;
    }

    public function message(): string
    {
        return match ($this->kind) {
            MemberKind::Method => \sprintf('Method `%s()` is never used.', $this->label),
            MemberKind::Constant => \sprintf('Constant `%s` is never used.', $this->label),
            MemberKind::EnumCase => \sprintf('Enum case `%s` is never used.', $this->label),
            MemberKind::Read => \sprintf('Property `%s` is never read.', $this->label),
            MemberKind::Write => \sprintf('Property `%s` is never written.', $this->label),
        };
    }
}
