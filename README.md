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
configuration, as `mago lint` will run it. A file PHPMD could not process is left out on both sides.

On PHPMD's six built-in rulesets: 28 equivalent, 17 approximate, none missing. Run
`bin/mago-migrate phpmd cleancode,codesize,controversial,design,naming,unusedcode --report=/tmp/r.md`
for the table.

## PHPMD rules as a Mago extension

Mago has no check for seventeen of PHPMD's rules, so `mago-migrate` ships them in a Mago extension,
`bin/phpmd-extension`. Fourteen are linter rules, run by `mago lint`:

- naming: `ShortVariable`, `LongVariable`, `ShortMethodName`, `ShortClassName`, `LongClassName`,
  `BooleanGetMethodName`;
- design and size: `StaticAccess`, `ExitExpression`, `CountInLoopExpression`, `NPathComplexity`,
  `ExcessiveClassLength`, `ExcessivePublicCount`, `TooManyPublicMethods`;
- unused code: `UnusedLocalVariable`.

`UnusedLocalVariable` reads no data flow, like PHPMD: in a method or function, with its closures and
anonymous classes, a name is unused when it appears once, or only on the left of `=` and the compound
assignments (`+=`, `??=`, `= &`). Anywhere else counts as a use: `$a['k'] = 1`, `unset($a)`, `"${a}"`,
a `compact('a')` argument, while a closure's `use ($a)` is no occurrence at all. PDepend's parser also
reads a few static property accesses as a call named by a local variable, `new Foo::$bar()`,
`Foo::$bar->baz()[0]`, `Foo::$bar[0]()` and `Foo::$bar()`, and the rule does the same.

`CouplingBetweenObjects`, `NumberOfChildren` and `DepthOfInheritance` need the class hierarchy, which a
linter rule does not see: they run in an analyzer plugin, by `mago analyze`, and their issues are named
`mago-migrate-phpmd/phpmd-coupling-between-objects`, `mago-migrate-phpmd/phpmd-number-of-children` and
`mago-migrate-phpmd/phpmd-depth-of-inheritance`. They count what PDepend counts, and PDepend only knows
the classes it parsed: the plugin only follows the hierarchy of the classes Mago analyses, not those
of its `includes` such as `vendor`, nor built-in ones. Point Mago's `paths` at what PHPMD checks.

- `NumberOfChildren`: the project's classes that extend the class directly, not anonymous classes.
- `DepthOfInheritance`: one per parent class, and one more for the first vendor or built-in parent,
  where the chain ends. A class extending `\RuntimeException` has two parents. With a `maximum`
  property PHPMD reports above it, with `minimum` at it.
- `CouplingBetweenObjects`: the types a class's methods and properties name, in code and in
  `@return`, `@throws` and `@var` annotations, without its ancestors and descendants. A class that
  implements a vendor or built-in interface is still coupled to it, while a vendor parent class is not
  counted. An unqualified name in a docblock is not read in the file's namespace: PDepend takes the
  first class it parsed with that name, in any namespace, or a type of its own. When several project
  classes share that name, the plugin takes the first by name, which may not be the one PDepend
  parsed first.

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
Mago with the extension about 0.6 s. The analyzer plugin: `mago analyze` takes about 0.9 s
without it, 2 s with `CouplingBetweenObjects`, 2.2 s with the three rules.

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
- A worker handles several of Mago's requests at once, each in a fiber, and a codebase request
  suspends the fiber that makes it. Never keep a request's `Codebase` (or anything about the file
  being analysed) in the plugin's properties: another request runs meanwhile, and the first one then
  asks Mago through a codebase whose request may be over. Mago never answers that, and after 30 s
  the run fails with "did not answer request N". The plugin builds a `Hierarchy` per request and only
  shares what Mago answered. Asking for many classes in one request
  (`Codebase::getMultipleClassLikes()`) saves round trips, and only hid the race.
- The worker's standard output is the protocol channel, so a PHP warning there breaks it: an invalid
  `ignorepattern` fails when the worker starts.

Two Mago limits to know: an extension rule cannot be configured under `[linter.rules]` (Mago rejects
the unknown name), and `mago lint --only` leaves extension rules out.

## What the parity run found on Kimai

All six built-in rulesets with their defaults, findings matched by file and line (or by the method or
class they are reported on, as the two tools disagree on where a method starts):

- `ExcessiveMethodLength`, `TooManyFields`, `ErrorControlOperator`: identical.
- The seventeen extension rules: identical, messages included, among them `StaticAccess` (198),
  `ShortVariable` (287), `NPathComplexity` (106), `CouplingBetweenObjects` (74), `LongVariable` (67),
  `TooManyPublicMethods` (22), `UnusedLocalVariable` (15), `NumberOfChildren` (2). With their thresholds at 0,
  `CouplingBetweenObjects`, `NumberOfChildren` and `DepthOfInheritance` give the same values as PHPMD
  for all 965 classes.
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

`UnusedLocalVariable` was also checked on the Symfony packages in Kimai's `vendor` (about 4,450 files):
the same 160 findings as PHPMD, messages included. PHPMD took about 101 s, `mago lint` with the
extension about 1.8 s, 0.8 s without it. PHPMD could not process eight of those files, which are left
out, and three more stopped its whole run and were removed first.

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
