<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\PsalmParityChecker;
use MagoMigrate\Parity\PsalmRunner;
use PHPUnit\Framework\TestCase;

final class PsalmParityCheckerTest extends TestCase
{
    public function testAMagoIssueStandsForSeveralPsalmIssuesOnItsLineButOncePerIssue(): void
    {
        $comparisons = PsalmParityChecker::compare([
            new Finding('/a.php', 5, 'InvalidArgument', 'Argument 1.'),
            new Finding('/a.php', 5, 'InvalidArgument', 'Argument 2.'),
            new Finding('/a.php', 5, 'InvalidScalarArgument', 'Argument 1.'),
            new Finding('/a.php', 6, 'InvalidScalarArgument', 'Argument 1.'),
        ], [new Finding('/a.php', 5, 'invalid-argument', 'Argument #1.')]);

        self::assertSame([['InvalidArgument', 1, 1, 0], ['InvalidScalarArgument', 1, 1, 0]], self::counts($comparisons));
    }

    public function testAnIssueIsFoundUnderTheOtherCodeMagoGivesIt(): void
    {
        $comparisons = PsalmParityChecker::compare(
            [new Finding('/a.php', 5, 'LessSpecificReturnStatement', 'More general.')],
            [new Finding('/a.php', 5, 'invalid-return-statement', 'Invalid.'), new Finding('/a.php', 9, 'invalid-return-statement', 'Invalid.')],
        );

        self::assertSame([['LessSpecificReturnStatement', 1, 0, 0], ['invalid-return-statement', 0, 0, 1]], self::counts($comparisons));
    }

    /** The messages are those of Psalm 7.48.2 and Mago 1.67. */
    public function testADeclarationIsMatchedByTheFunctionOrClassItNames(): void
    {
        $comparisons = PsalmParityChecker::compare([
            new Finding('/a.php', 5, 'InvalidReturnType', "The declared return type 'int' for App\\A::first is incorrect, got 'string'"),
            new Finding('/a.php', 7, 'InvalidReturnStatement', "The inferred type 'string' does not match the declared return type 'int' for App\\A::first"),
            new Finding('/a.php', 15, 'InvalidReturnType', "The declared return type 'int' for App\\A::second is incorrect, got 'string'"),
            new Finding('/b.php', 9, 'MissingConstructor', 'App\\B has an uninitialized property App\\B::$c, but no constructor'),
            new Finding('/b.php', 9, 'MissingConstructor', 'App\Child has an uninitialized property App\B::$c, but no constructor'),
        ], [
            new Finding('/a.php', 7, 'invalid-return-statement', 'Invalid return type for function `App\A::first`: expected `int`, but found `string`.'),
            new Finding('/b.php', 3, 'missing-constructor', 'Class `App\B` has typed properties without default values but no constructor to initialize them.'),
            // Reported in the file of the class that inherits the property.
            new Finding('/child.php', 3, 'missing-constructor', 'Class `App\Child` has typed properties without default values but no constructor to initialize them.'),
        ]);

        self::assertSame([['InvalidReturnStatement', 1, 0, 0], ['InvalidReturnType', 1, 1, 0], ['MissingConstructor', 2, 0, 0]], self::counts($comparisons));
    }

    public function testOnlyTheErrorsOfPsalmAreRead(): void
    {
        $issue = ['type' => 'UndefinedClass', 'message' => 'No such class.', 'file_path' => '/gone/a.php', 'line_from' => 3, 'line_to' => 4, 'from' => 30, 'to' => 40];
        $findings = PsalmRunner::read((string) json_encode([['severity' => 'error'] + $issue, ['severity' => 'info'] + $issue]));

        self::assertEquals([new Finding('/gone/a.php', 3, 'UndefinedClass', 'No such class.', 4)], $findings);
    }

    public function testAnIssueOfATraitIsReadOnceButNotAPropertyEachClassInherits(): void
    {
        $issue = ['severity' => 'error', 'file_path' => '/gone/a.php', 'line_from' => 3, 'line_to' => 3, 'from' => 30, 'to' => 40];
        $findings = PsalmRunner::read((string) json_encode([
            ['type' => 'PossiblyNullArgument', 'message' => 'Argument 1 of A::set.'] + $issue,
            ['type' => 'PossiblyNullArgument', 'message' => 'Argument 1 of B::set.'] + $issue,
            ['type' => 'MissingConstructor', 'message' => 'A has an uninitialized property.'] + $issue,
            ['type' => 'MissingConstructor', 'message' => 'B has an uninitialized property.'] + $issue,
        ]));

        self::assertSame(['PossiblyNullArgument', 'MissingConstructor', 'MissingConstructor'], array_map(static fn (Finding $finding): string => $finding->check, $findings));
    }

    /**
     * @param list<Comparison> $comparisons
     *
     * @return list<array{string, int, int, int}>
     */
    private static function counts(array $comparisons): array
    {
        return array_map(static fn (Comparison $comparison): array => [$comparison->sourceRules[0] ?? $comparison->magoCodes[0], \count($comparison->matched), \count($comparison->sourceOnly), \count($comparison->magoOnly)], $comparisons);
    }
}
