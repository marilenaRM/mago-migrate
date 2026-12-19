# mago-migrate

Moves a PHP quality tool's configuration to [Mago](https://github.com/carthage-software/mago), and measures
whether Mago then reports what the old tool reported.

Mago is written in Rust: on [Kimai](https://github.com/kimai/kimai)'s `src/` (1047 files, 8 cores),
PHPMD with its six built-in rulesets takes about 22 s; `mago lint` with the migrated rules about
75 ms, and `mago analyze` (which takes over PHPMD's unused-code and undefined-variable rules) under 1 s.

A configuration file can be translated in seconds. What the translation does not tell you is whether
the new tool agrees with the old one. So `mago-migrate` does both: it writes the `mago.toml`, then runs
both tools on your code and lists, rule by rule, the findings only one of them reports.

PHPMD is the first source supported.

## Usage

Not on Packagist yet: clone the repository and run `composer install`, then call `bin/mago-migrate`
from the project to migrate.

Translate a ruleset file, or PHPMD's built-in names:

```bash
bin/mago-migrate phpmd phpmd.xml --path=src --include=vendor --output=mago.toml --report=MIGRATION.md
```

Compare PHPMD and Mago on your code (PHPMD must be installed):

```bash
bin/mago-migrate parity phpmd phpmd.xml --path=src --report=PARITY.md
```

`--include=vendor` lets Mago read your dependencies for their types without reporting on them. The
parity command adds it on its own when the workspace has a `vendor` directory: without it, Mago cannot
tell that a method overrides a vendor class.

## Rule statuses

- **equivalent**: Mago reports the same findings as PHPMD, on the fixtures under
  `tests/Fixtures/phpmd` (the test suite fails otherwise) and on Kimai.
- **approximate**: Mago checks the same thing with known differences, written in the report.
- **missing**: Mago has no check for it. Keep the source tool for that rule, or write it as a Mago
  extension.

Thresholds are translated: PHPMD reports a metric once it reaches its threshold, Mago once it exceeds
it, so PHPMD's `reportLevel = 10` becomes Mago's `method-threshold = 9`.

Every migrated rule is enabled, some Mago rules being off by default, and set to the `Error` level,
since PHPMD fails on any violation. The parity run lints the whole project with the generated
configuration, as `mago lint` will run it.

On PHPMD's six built-in rulesets: 15 equivalent, 16 approximate, 14 missing. Run
`bin/mago-migrate phpmd cleancode,codesize,controversial,design,naming,unusedcode --report=/tmp/r.md`
for the table.

## PHPMD rules as a Mago extension

Mago has no check for `StaticAccess`, `ExitExpression` and `ShortVariable`, so `mago-migrate` ships
them as PHP rules of a Mago extension, `bin/phpmd-extension`. When a ruleset uses one of them, the
generated `mago.toml` starts that worker:

```toml
[extension-hosts.mago-migrate-phpmd]
command = ["php", "vendor/bin/phpmd-extension"]
environment = { MAGO_MIGRATE_PHPMD_RULES = "{\"ShortVariable\":{\"minimum\":\"3\",\"exceptions\":\"\"}}" }
```

The environment holds the rules to run and their PHPMD properties (`minimum`, `exceptions`,
`ignorepattern`), so the PHPMD ruleset can go once migrated. The worker does not: keep mago-migrate as
a dev dependency of the project. Mago starts it from the directory of `mago.toml`, so the command
assumes `mago.toml` sits next to `vendor`.

The rules follow PHPMD's own logic, quirks included: `Foo::create()->run()` is not a static access, and
a short variable first seen in a `catch`, a method call's arguments or a `for` initialisation is never
reported in that method.

They run in PHP, so they cost more than Mago's own rules, though far less than PHPMD. On Kimai, with
these three rules: PHPMD about 11 s, Mago without the extension about 90 ms, with it about 0.4 s.
Most of a rule's cost is the PHP code walking the nodes Mago sends, so a rule should only look at the
nodes it needs: `ShortVariable` went from 1.3 s to 0.3 s by checking the context of short names only.

Two Mago limits to know: an extension rule cannot be configured under `[linter.rules]` (Mago rejects
the unknown name), and `mago lint --only` leaves extension rules out.

## What the parity run found on Kimai

All six built-in rulesets with their defaults, findings matched by file and line (or by the method or
class they are reported on, as the two tools disagree on where a method starts):

- `ExcessiveMethodLength`, `TooManyFields`, `ErrorControlOperator`: identical.
- `StaticAccess` (198) and `ShortVariable` (287), through the extension: identical. The parity run
  drops PHPMD's duplicate findings on a trait's first method, and matches the findings PHPMD reports
  on line 0 by file and message.
- `IfStatementAssignment`: PHPMD 84, Mago 1. Mago only reports an assignment that is the whole
  condition, not one nested in it such as `null === ($meta = $activity->getMetaField($name))`.
- `UnusedFormalParameter`: 92 reported by PHPMD only, all parameters a method keeps because it
  overrides a parent (`buildForm(FormBuilderInterface $builder, array $options)`). Mago leaves them out.
- `MissingImport`: Mago reports 568 more, in type declarations and `catch` clauses.
- `ExcessiveClassComplexity`: 24 classes PHPMD reports and Mago does not; PHPMD sums its methods'
  complexity, Mago measures the class.

## Limits

- Custom PHPMD rules (`<rule class="…">`) and rulesets outside PHPMD's own are listed, not migrated.
- `@SuppressWarnings(PHPMD.…)` annotations are not translated to Mago's `@mago-expect`: suppressed
  findings would show up as Mago-only in a parity run (Kimai has none, so this is untested).
- Mago enables many rules by default and `mago analyze` reports type errors PHPMD never looked for;
  the generated `mago.toml` only configures the migrated rules.

## Development

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## License

MIT
