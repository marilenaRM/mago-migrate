<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

use Arkitect\Analyzer\ClassDescription;
use Arkitect\Analyzer\FullyQualifiedClassName;
use Arkitect\Expression\Expression;
use Arkitect\Rules\ArchRule;

/**
 * One phpArkitect rule: the classes it selects (`that`), what they must satisfy (`should`).
 */
final readonly class Rule
{
    private const string ANY = 'AnyClass';

    /**
     * @param int              $index   its number, from 1, in the order of the configuration
     * @param int              $set     the index of its class set
     * @param list<Expression> $thats
     * @param list<Expression> $shoulds
     * @param list<string>     $except  class patterns the rule leaves out
     */
    public function __construct(
        public int $index,
        public int $set,
        public ArchRule $archRule,
        public array $thats,
        public array $shoulds,
        public string $because,
        public array $except = [],
    ) {
    }

    /** The rule as the report names it: its number and phpArkitect's own words. */
    public function label(): string
    {
        // Some expressions name the class they describe: "X should be final".
        $describe = static fn (Expression $expression): string => preg_replace('/^'.self::ANY.' /', '', $expression->describe(self::anyClass(), '')->toString()) ?? '';
        // A `that` reads as phpArkitect's `should`: "should reside in" becomes "reside in".
        $that = [] === $this->thats ? 'all classes' : 'classes that '.implode(' and ', array_map(static fn (Expression $expression): string => preg_replace('/^should (not )?/', '$1', $describe($expression)) ?? $describe($expression), $this->thats));
        $except = [] === $this->except ? '' : ' except '.implode(', ', $this->except);

        return \sprintf('Rule #%d: %s%s %s', $this->index, $that, $except, implode(' and ', array_map($describe, $this->shoulds)));
    }

    /** The tag the plugin and guard put on the issues of this rule, which the parity reads back. */
    public function tag(): string
    {
        return \sprintf('phpArkitect rule #%d.', $this->index);
    }

    public static function indexOf(string $tag): ?int
    {
        return 1 === preg_match('/^phpArkitect rule #(\d+)\.$/', $tag, $matches) ? (int) $matches[1] : null;
    }

    /** describe() takes a class: a few expressions name it, the label leaves it out. */
    private static function anyClass(): ClassDescription
    {
        return new ClassDescription(FullyQualifiedClassName::fromString(self::ANY), [], [], [], false, false, false, false, false, false, [], [], [], '');
    }
}
