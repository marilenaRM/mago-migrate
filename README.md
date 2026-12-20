# mago-migrate

Moves a PHP quality tool's configuration to [Mago](https://github.com/carthage-software/mago), and measures
whether Mago then reports what the old tool reported.

Mago is written in Rust: on [Kimai](https://github.com/kimai/kimai)'s `src/` (1047 files, 8 cores),
PHPMD with its six built-in rulesets takes about 22 s; `mago lint` with the migrated rules about
75 ms, and `mago analyze` (which takes over PHPMD's unused-code and undefined-variable rules) under 1 s.

A configuration file can be translated in seconds. What the translation does not tell you is whether
the new tool agrees with the old one. So `mago-migrate` does both: it writes the `mago.toml`, then runs
both tools on your code and lists, rule by rule, the findings only one of them reports.

Two sources are supported: PHPMD, whose rules become `mago lint` and `mago analyze` checks, and
PHP-CS-Fixer, whose fixers become `mago fmt` settings and `mago lint` fixes.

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

Translate a PHP-CS-Fixer configuration file, or a rule list as `--rules` takes it, and compare (PHP-CS-Fixer
must be installed):

```bash
bin/mago-migrate php-cs-fixer .php-cs-fixer.dist.php --path=src --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity php-cs-fixer .php-cs-fixer.dist.php --path=src --report=PARITY.md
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

On PHPMD's six built-in rulesets: 26 equivalent, 16 approximate, 3 missing. Run
`bin/mago-migrate phpmd cleancode,codesize,controversial,design,naming,unusedcode --report=/tmp/r.md`
for the table.

## PHPMD rules as a Mago extension

Mago has no check for fourteen of PHPMD's rules, so `mago-migrate` ships them in a Mago extension,
`bin/phpmd-extension`. Thirteen are linter rules, run by `mago lint`:

- naming: `ShortVariable`, `LongVariable`, `ShortMethodName`, `ShortClassName`, `LongClassName`,
  `BooleanGetMethodName`;
- design and size: `StaticAccess`, `ExitExpression`, `CountInLoopExpression`, `NPathComplexity`,
  `ExcessiveClassLength`, `ExcessivePublicCount`, `TooManyPublicMethods`.

`CouplingBetweenObjects` needs the class hierarchy, which a linter rule does not see: it is an analyzer
plugin, run by `mago analyze`, and its issues are named `mago-migrate-phpmd/phpmd-coupling-between-objects`.
It counts what PDepend counts: the types a class's methods and properties name, in code and in
`@return`, `@throws` and `@var` annotations, without its ancestors and descendants. PDepend only knows
the classes it parsed, so the plugin only follows the hierarchy of classes outside `vendor`: a class
that implements a vendor or built-in interface is still coupled to it, while a vendor parent class is
not counted. An unqualified name in a docblock is not read in the file's namespace: PDepend takes the
first class it parsed with that name, in any namespace, or a type of its own. When several project
classes share that name, the plugin takes the first by name, which may not be the one PDepend parsed
first.

When a ruleset uses one of them, the generated `mago.toml` starts that worker:

```toml
[extension-hosts.mago-migrate-phpmd]
command = ["php", "vendor/bin/phpmd-extension"]
environment = { MAGO_MIGRATE_PHPMD_RULES = "{\"ShortVariable\":{\"minimum\":\"3\",\"exceptions\":\"\"}}" }
```

The environment holds the rules to run and their PHPMD properties, so the PHPMD ruleset can go once
migrated. The worker does not: keep mago-migrate as a dev dependency of the project. Mago starts it from
the directory of `mago.toml`, so the command assumes `mago.toml` sits next to `vendor`.

The rules follow PHPMD's own logic, read from its source, quirks included. For example,
`Foo::create()->run()` is not a static access. A short variable first seen in a `catch`, a method call's
arguments or a `for` initialisation is never reported in that method. `CountInLoopExpression` only
looks at a loop's condition, in class methods. `BooleanGetMethodName` reads the `@return` docblock, not
the native return type. `NPathComplexity` follows PDepend's own count, which a ternary's condition
changes depending on parentheses. An anonymous class belongs to the method around it: its code counts
there, and its methods are not checked on their own. `StaticAccess` names the class as PDepend does,
with a leading backslash when it is imported or written fully qualified. `ExcessiveClassLength` with
`ignore-whitespace` is left approximate: PHPMD's count of executable lines is not reproduced.

Like PHPMD, the worker restarts PHP without Xdebug when it is loaded: Xdebug slows the rules down and
caps how deep they can recurse.

They run in PHP, so they cost more than Mago's own rules, though far less than PHPMD. On Kimai, with
the thirteen rules at their defaults: PHPMD about 14 s, Mago without the extension about 90 ms, with it
about 1 s. `NPathComplexity` alone, the most costly as it walks every method whole: PHPMD about 10.5 s,
Mago with the extension about 0.6 s. `CouplingBetweenObjects`: `mago analyze` takes about 0.9 s
without the plugin and 1.8 s with it.

Writing such a rule, a few things matter:

- Mago sends an extension rule only the subtrees of the nodes it targets, without their ancestors. A
  rule that needs to know which method or class a node is in targets that method or class and looks
  down from it. A rule targeting the call itself found nothing on its own, and only worked when
  another rule made Mago send the whole method. The test suite runs each rule alone for that reason.
  `SourceFile::getNodes()` only holds the nodes Mago sent, so a namespace declaration is never there:
  the extension reads namespaces from PHP's tokens.
- The parity run matches findings by place, not by message. The test suite also compares the
  messages of each extension rule with PHPMD's: that is how a wrong class name in `StaticAccess`
  messages showed up.
- Most of the cost is the PHP code walking the nodes, not the protocol. Read the nodes of a kind from
  Mago's index (`SourceFile::getNodes()`) instead of walking every node: `ShortVariable` went from
  1.3 s to 0.3 s that way.
- An analyzer plugin asks Mago for the codebase's metadata. Ask for many classes in one request
  (`Codebase::getMultipleClassLikes()`): after listing every class name, one request per candidate
  class, from four workers at once, left Mago waiting 30 s on workers that had all answered, and the
  run failed. With one worker, or with one request for all the candidates, it did not stall. The
  plugin now asks for each class's references in one request.
- The worker's standard output is the protocol channel, so a PHP warning there breaks it: an invalid
  `ignorepattern` fails when the worker starts.

Two Mago limits to know: an extension rule cannot be configured under `[linter.rules]` (Mago rejects
the unknown name), and `mago lint --only` leaves extension rules out.

## What the parity run found on Kimai

All six built-in rulesets with their defaults, findings matched by file and line (or by the method or
class they are reported on, as the two tools disagree on where a method starts):

- `ExcessiveMethodLength`, `TooManyFields`, `ErrorControlOperator`: identical.
- The fourteen extension rules: identical, messages included, among them `StaticAccess` (198),
  `ShortVariable` (287), `NPathComplexity` (106), `CouplingBetweenObjects` (74), `LongVariable` (67),
  `TooManyPublicMethods` (22). With its threshold at 0, `CouplingBetweenObjects` gives the same value
  as PHPMD for all 965 classes.
  With its threshold at 1, `NPathComplexity` gives the same count as PHPMD for all 4854 methods. The
  parity run drops PHPMD's duplicate variable name findings in traits, and matches the findings PHPMD
  reports on line 0 by file and message.
- `IfStatementAssignment`: PHPMD 84, Mago 1. Mago only reports an assignment that is the whole
  condition, not one nested in it such as `null === ($meta = $activity->getMetaField($name))`.
- `UnusedFormalParameter`: 92 reported by PHPMD only, all parameters a method keeps because it
  overrides a parent (`buildForm(FormBuilderInterface $builder, array $options)`). Mago leaves them out.
- `MissingImport`: Mago reports 568 more, in type declarations and `catch` clauses.
- `ExcessiveClassComplexity`: 24 classes PHPMD reports and Mago does not; PHPMD sums its methods'
  complexity, Mago measures the class.

## PHP-CS-Fixer

A fixer becomes `mago fmt` settings, or a `mago lint` rule whose fix changes the same code. The
configuration is read as PHP-CS-Fixer reads it: rule sets such as `@Symfony` expanded, each fixer's
options resolved against its defaults, risky fixers refused unless the configuration allows them.

The statuses mean what they mean for PHPMD, checked another way. A formatter has no findings to
match: it rewrites code. For every fixer the mapping calls equivalent, the test suite takes the code
samples PHP-CS-Fixer documents the fixer with, and checks on each sample the fixer changes that Mago
reaches the code the fixer produces, and leaves the fixer nothing to change. A lint rule's fix must
not do more than the fixer: Mago's `no-empty-loop` removes an empty loop where `empty_loop_body`
only rewrites its body, so that fixer is missing. A fixer whose Mago rule only reports the code, such
as `strict_comparison` and `identity-comparison`, is approximate, and the tests check that Mago
reports every sample.

On the common rule sets:

| Set | Fixers | Equivalent | Approximate | Missing |
|---|---|---|---|---|
| `@PSR12` | 51 | 36 | 9 | 6 |
| `@PER-CS` | 62 | 44 | 11 | 7 |
| `@Symfony` | 151 | 75 | 18 | 58 |
| `@Symfony` + `@Symfony:risky` | 191 | 78 | 22 | 91 |

Of the 91 missing fixers in `@Symfony` + `@Symfony:risky`, 27 rewrite docblocks or PHPUnit tests
(`phpdoc_*`, `php_unit_*`), which Mago leaves alone; most others rewrite code Mago has no fix for
(`no_superfluous_phpdoc_tags`, `no_useless_concat_operator`, `fully_qualified_strict_types`,
`global_namespace_import`…). Keep PHP-CS-Fixer for those, with only those rules.

Mago's formatter prints the whole file, so it also formats what the configuration leaves free. Where
Mago can leave such code as written, the generated configuration says so:

- `print-width = 1000`: PHP-CS-Fixer never breaks a line for its length. At Mago's 120 columns, on
  Symfony, PHP-CS-Fixer then wanted to join 576 broken `throw` statements back (`single_line_throw`)
  and Mago rewrote 1486 files, against 844 at 1000 columns with the same other settings.
- the `preserve-breaking-*` settings keep a construct broken over lines as written, unless a fixer
  joins it (`method_argument_space` with `on_multiline: ensure_single_line`) or moves the break
  (`operator_linebreak`). A fixer that only joins some calls, such as `single_line_throw`, leaves the
  setting on for the others. Keeping argument and parameter lists broken cut the lines Mago removes
  from 4392 to 2599 on Kimai, and from 6407 to 5037 on Symfony.
- imports keep their order unless `ordered_imports` sorts them; empty bodies keep their closing brace
  on its own line unless `single_line_empty_body` joins them; promoted constructor parameters are not
  broken unless `multiline_promoted_properties` asks.
- `php-version` comes from `require.php` in `composer.json`, as PHP-CS-Fixer takes it: without it
  Mago prints the latest PHP's syntax, and turned `(new Finder())->files()` into PHP 8.4's
  `new Finder()->files()` in Kimai, which requires PHP 8.2.

The parity command runs Mago on a copy of the files the configuration's finder lists (`mago lint
--fix`, then `mago fmt`), then PHP-CS-Fixer with the original configuration, before and after. It
reports what PHP-CS-Fixer still changes after Mago and did not before, by fixer, and how many lines
Mago rewrites in code PHP-CS-Fixer accepted: the one-time cost of the migration.

### What the parity run found

On Kimai's `src/` (1047 files, its own configuration: 112 fixers once expanded, 60 equivalent, 15
approximate, 37 missing), PHP-CS-Fixer has nothing left to change after Mago. Mago reformats 422
files (+3070/−2599 lines), mostly what the configuration leaves free; without the defaults above it
reformatted 678 files (+9735/−6259) and broke 27 of them for PHP 8.2.

On Symfony 6.4's `src/` (2968 files in its finder, `@Symfony` + `@Symfony:risky`: 204 fixers, 82
equivalent, 22 approximate, 100 missing), PHP-CS-Fixer already changed 37 files before Mago, as its
newer version disagrees with the code. After Mago, counting each fixer once per file, it
finds 61 more changes: 27 for missing fixers (`no_useless_concat_operator` 11 files,
`no_superfluous_phpdoc_tags` 8, `phpdoc_*`), 22 for approximate ones, and 12 for equivalent ones
cleaning up after another fixer, such as `no_trailing_whitespace` after `phpdoc_trim`. Mago
reformats 832 files (+6144/−5037).

PHP-CS-Fixer checks Kimai's `src/` in about 14 s; `mago fmt --check` in about 0.1 s.

## Limits

- Custom PHPMD rules (`<rule class="…">`) and rulesets outside PHPMD's own are listed, not migrated.
- `@SuppressWarnings(PHPMD.…)` annotations are not translated to Mago's `@mago-expect`: suppressed
  findings would show up as Mago-only in a parity run (Kimai has none, so this is untested).
- Mago enables many rules by default and `mago analyze` reports type errors PHPMD never looked for;
  the generated `mago.toml` only configures the migrated rules.
- PHP-CS-Fixer custom fixers are listed, not migrated.
- The rule sets are expanded by the PHP-CS-Fixer mago-migrate installs. The parity command warns when
  the workspace runs another minor version, whose sets may list other fixers.
- The PHP-CS-Fixer statuses rest on PHP-CS-Fixer's own code samples, a few per fixer. A fixer can
  agree on every sample and still differ on real code: the parity run on your code is the check that
  counts.

## Development

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## License

MIT
