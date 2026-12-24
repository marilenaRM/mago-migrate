<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

enum MemberKind: string
{
    case Method = 'method';
    case Constant = 'constant';
    case EnumCase = 'case';
    case Read = 'read';
    case Write = 'write';

    /** A property is two members: one is read, the other written. */
    public function isProperty(): bool
    {
        return self::Read === $this || self::Write === $this;
    }

    public function code(): string
    {
        return match ($this) {
            self::Method => 'unused-method',
            self::Constant => 'unused-constant',
            self::EnumCase => 'unused-enum-case',
            self::Read => 'never-read-property',
            self::Write => 'never-written-property',
        };
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn (self $kind): string => $kind->code(), self::cases());
    }
}
