# mago-migrate

Moves a PHP quality tool's configuration to [Mago](https://github.com/carthage-software/mago), and measures
whether Mago then reports what the old tool reported.

Mago is written in Rust: on [Kimai](https://github.com/kimai/kimai)'s `src/` (1047 files, 8 cores),
PHPMD with its six built-in rulesets takes about 22 s; `mago lint` with the migrated rules about
75 ms, and `mago analyze` (which takes over PHPMD's unused-code and undefined-variable rules) under 1 s.

A configuration file can be translated in seconds. What the translation does not tell you is whether
the new tool agrees with the old one. So `mago-migrate` does both: it writes the `mago.toml`, then runs
both tools on your code and lists, rule by rule, the findings only one of them reports.

PHPMD and Deptrac are supported.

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

Translate a Deptrac configuration into `mago guard` restrictions and the Deptrac plugin, then compare
them with Deptrac (Deptrac must be installed). Write the `mago.toml` next to the `deptrac.yaml`: its
paths are relative to it.

```bash
bin/mago-migrate deptrac deptrac.yaml --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity deptrac deptrac.yaml --report=PARITY.md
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

## Deptrac layers as `mago guard` restrictions

Deptrac allows by default: only a dependency from one layer onto a layer its ruleset does not list is a
violation, and code outside every layer may use anything. Mago's perimeter rules are allowlists for a
namespace, so they would forbid every unlisted dependency. Its restrictions match Deptrac instead:
each layer becomes one `[[guard.perimeter.restrictions]]` per selector, with `deny-from` naming the
layers that may not use it. When that list is longer than the one of the code allowed to use the
layer, and every class sits in at most one layer Mago can select, the restriction is written with
`allow-from` instead.

How a layer is selected:

- A pattern that is a namespace, `^App\\Domain\\.*`, and a `composer` collector become globs:
  `App\Domain\**` for the classes depended on, `App\Domain\` for the code depending on them. They
  hold for code written later.
- Any other `classLike`, `className`, `classNameRegex`, `class`, `interface`, `trait`, `directory`,
  `bool` or `layer` collector is resolved against the classes found today, and those classes grouped
  into the fewest namespaces that hold nothing else. Run the migration again when a namespace joins
  the layer.
- Mago tells the code depending on a layer apart by namespace only: a class sharing its namespace with
  a class of another layer, or of none, is not checked as a depender by guard. The report names those,
  and the plugin checks them.
- `extends`, `implements`, `inherits` and `uses` select classes by their inheritance, which guard
  cannot read: the plugin below checks those layers. `attribute`, `method`, `functionName`, `glob`
  and the other collectors that read the code itself are not translated: the layer is reported as
  missing, and its uses of other layers go unchecked.
- `skip_violations` go to a guard baseline: with `--output`, the command runs `mago guard` once and
  records what it reports in the skipped classes' files, as `mago-guard-baseline.toml` next to the
  `mago.toml` (`--baseline` names another file). Mago keeps them by file and counts them: a further
  use of a skipped class in that file is reported, and a use by another class of the same file is
  skipped too.
- Only `deptrac.yaml` (and older `depfile.yaml`) configurations are read, not `deptrac.php` ones.

### The Deptrac plugin

Guard does not count docblock types, `instanceof` nor `catch` as dependencies, cannot select a class
by its inheritance, tells dependers apart by namespace only, and reads a private collector as a public
one. The generated `mago.toml` also registers an analyzer plugin, `bin/deptrac-extension`, that
reports what guard leaves out, in Deptrac's words (`mago-migrate-deptrac/deptrac-layer`): it reads the
same `deptrac.yaml`, resolves docblocks the way Deptrac does (templates and aliases left out), follows
the inheritance through Mago's codebase, and skips what guard already reports. Run both:

```bash
vendor/bin/mago guard
vendor/bin/mago analyze
```

The plugin runs in PHP, so mago-migrate must be a dev dependency of the project.

Deptrac also reports a parent's dependencies again on each subclass in another layer; Mago reports
them once, on the parent. And Mago reports `use` statements, which Deptrac leaves out unless its
analyser lists the `use` type.

On [symfony/ai](https://github.com/symfony/ai) (99 layers, 1,173 classes in 1,258 files, 8 cores), the
generated configuration has 120 restrictions, and with its own ruleset both tools report nothing.
With a stricter ruleset (the agent component and the platform bridges may no longer use the platform
component), Deptrac reports 7,836 violations, 5,376 once counted by file, line and class depended on.
`mago guard` alone reports 4,875 of those; with the plugin, Mago reports 5,199, and nothing else. The
177 left are all inherited dependencies. In the same run, Deptrac took about 5 s, `mago guard` about
0.2 s and `mago analyze` about 1.9 s with the plugin (0.8 s without).

## Limits

- Custom PHPMD rules (`<rule class="…">`) and rulesets outside PHPMD's own are listed, not migrated.
- Deptrac's limits are listed in its section above.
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
