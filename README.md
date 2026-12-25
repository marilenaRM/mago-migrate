# mago-migrate

Moves a PHP quality tool's configuration to [Mago](https://github.com/carthage-software/mago), and measures
whether Mago then reports what the old tool reported.

Mago is written in Rust: on [Kimai](https://github.com/kimai/kimai)'s `src/` (1047 files, 8 cores),
PHPMD with its six built-in rulesets takes about 22 s; `mago lint` with the migrated rules about
75 ms, and `mago analyze` (which takes over PHPMD's unused-code and undefined-variable rules) under 1 s.

A configuration file can be translated in seconds. What the translation does not tell you is whether
the new tool agrees with the old one. So `mago-migrate` does both: it writes the `mago.toml`, then runs
both tools on your code and lists, rule by rule, the findings only one of them reports.

Eight sources are supported: PHPMD, whose rules become `mago lint` and `mago analyze` checks,
PHP-CS-Fixer, whose fixers become `mago fmt` settings and `mago lint` fixes, PHP_CodeSniffer, whose
sniffs become `mago fmt` settings and `mago lint` rules, PHP Insights, which runs sniffs, fixers and
checks of its own, Twig-CS-Fixer, whose rules become `mago twig:fmt` and `mago twig:lint`, Deptrac, whose layers
become `mago guard` restrictions, and phpArkitect, whose rules become `mago guard` rules and an
analyzer plugin. A PHPStan configuration's level becomes `mago analyze`'s own checks, and its
custom rules run unchanged inside `mago analyze` through
[mago-phpstan-bridge](https://github.com/marilenaRM/mago-phpstan-bridge). A Psalm configuration becomes
`mago analyze` and `mago lint` checks.

## Usage

Not on Packagist yet: clone the repository and run `composer install`, then call `bin/mago-migrate`
from the project to migrate.

PHP 8.3.16, 8.4.3, 8.5 or 8.6 at least: the branches that Mago and Psalm 7 support and that still get
security fixes. Run the latest patch of your branch.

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

Translate a PHP_CodeSniffer ruleset, or standard names such as `PSR12`, and compare (PHP_CodeSniffer must
be installed for both). The paths are the ruleset's `<file>` elements unless `--path` is given:

```bash
bin/mago-migrate phpcs phpcs.xml --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity phpcs phpcs.xml --report=PARITY.md
```

Translate a PHP Insights configuration, or the defaults of a project without one by naming its directory,
and compare (PHP Insights must be installed for both). It checks the whole project unless `--path` is
given:

```bash
bin/mago-migrate phpinsights phpinsights.php --path=src --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity phpinsights phpinsights.php --path=src --report=PARITY.md
```

Translate a Twig-CS-Fixer configuration, or the defaults of a project without one by naming its directory,
and compare (Twig-CS-Fixer must be installed for both). The paths are the finder's unless `--path` is
given:

```bash
bin/mago-migrate twig-cs-fixer .twig-cs-fixer.dist.php --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity twig-cs-fixer .twig-cs-fixer.dist.php --report=PARITY.md
```

A configuration with another name, such as `tools/twig-cs-fixer.php`, is read from the current directory, as
Twig-CS-Fixer does; name another one with `--workspace`.

Translate a Deptrac configuration into `mago guard` restrictions and the Deptrac plugin, then compare
them with Deptrac (Deptrac must be installed). Write the `mago.toml` next to the `deptrac.yaml`: its
paths are relative to it.

```bash
bin/mago-migrate deptrac deptrac.yaml --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity deptrac deptrac.yaml --report=PARITY.md
```

Translate a phpArkitect configuration, then compare (phpArkitect must be installed). The paths of
the `mago.toml` are relative to its own directory, which Mago runs from: it may sit apart from the
`phparkitect.php`, for instance at the project's root for a `config/phparkitect.php`. A
`phparkitect-baseline.json` next to the `phparkitect.php` goes to a guard baseline,
`mago-guard-baseline.toml` next to the `mago.toml` unless `--baseline` names another file.

```bash
bin/mago-migrate phparkitect phparkitect.php --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity phparkitect phparkitect.php --report=PARITY.md
```

Translate a Psalm configuration (Psalm need not be installed), and compare (it must be). The paths are relative to the directory of
the `mago.toml`, which must hold the code:

```bash
bin/mago-migrate psalm psalm.xml --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity psalm psalm.xml --report=PARITY.md
```

`--include=vendor` lets Mago read your dependencies for their types without reporting on them. The
parity command adds it on its own when the workspace has a `vendor` directory: without it, Mago cannot
tell that a method overrides a vendor class.

## Rule statuses

- **equivalent**: Mago reports the same findings as the source tool on the fixtures under
  `tests/Fixtures` (the test suite fails otherwise); for PHPMD, on Kimai too.
- **approximate**: Mago checks the same thing with known differences, written in the report.
- **bridged**: a PHPStan rule that runs unchanged inside `mago analyze`, through mago-phpstan-bridge.
  `parity phpstan` compares its findings with PHPStan's on your code.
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

## PHPStan levels as `mago analyze` checks

From the project root:

```bash
bin/mago-migrate phpstan phpstan.neon --output=mago.toml --report=MIGRATION.md
bin/mago-migrate parity phpstan phpstan.neon --report=PARITY.md
```

PHPStan reads the configuration first (`phpstan dump-parameters`), includes merged. Its level becomes
`mago analyze` checks through an identifier → code table (`src/Phpstan/LevelMapping.php`): an
identifier maps to the Mago codes of every level up to the configured one, as `argument.type` is a
plain type error from level 5, a partially wrong union from level 7, a nullable value from level 8
and mixed from level 9, which Mago tells apart by code. Mago's analyzer descends from Psalm and
Hakana, not PHPStan: same concerns, other codes, other line choices, so most identifiers are
approximate; `tests/Fixtures/phpstan-levels` proves the equivalent ones at levels 0, 2, 5, 8 and max.
The table is curated, not exhaustive: an identifier it lacks shows up in the parity run as missing.

The generated `[analyzer]`:

- `ignore` lists every Mago code no identifier of the level maps to, so Mago reports what the level
  reports; remove a code to keep it.
- `minimum-fail-level = "Note"`, written along with those codes: Mago passes with warnings, such as
  `missing-return-type`, where PHPStan fails on every error. Custom rules fail the run either way; so
  does, with this setting, one the bridge cannot run on some code (`phpstan-bridge/MagoBridgeUnsupported`,
  a warning): add that code to `ignore` to pass without it.
- the settings the level's checks need: `check-missing-type-hints` from level 6,
  `find-overly-wide-return-types` and `check-dead-catch` from level 4, and those of
  checkUninitializedProperties, checkMissingOverrideMethodAttribute and
  exceptions.check.missingCheckedExceptionInThrows when they are on.
- treatPhpDocTypesAsCertain off ignores the conditions Mago finds redundant from PHPDoc types alone.
- `ignoreErrors` entries by identifier become `ignore` entries for its Mago codes, in the same paths;
  those by message cannot be translated (Mago words its issues its own way): record a baseline
  instead.
- excludePaths that are files or directories are read for their types (`[source] includes`), as
  PHPStan still autoloads their classes; patterns stay excludes.

Not translated: `@phpstan-ignore` comments (write `@mago-expect analysis:<code>`),
reportUnmatchedIgnoredErrors, and the `phpstan/*` extensions other than phpstan-symfony, phpstan-phpunit and phpstan-doctrine
(below): the report lists those the configuration includes.

The parity run starts PHPStan with the project's configuration and `mago analyze` with the migrated
one, and matches each PHPStan error to a Mago issue in the same file, on the same line or on a node
spanning it, with a code the identifier maps to. Mago issues no error matches are listed by code.

### PHPStan's custom rules through mago-phpstan-bridge

A project's own PHPStan rules, and those of third-party packages, are not rewritten: the bridge runs
them inside `mago analyze`, with Mago's inferred types. Install it next to PHPStan in the project
(it is not on Packagist yet: add the GitHub repository to `repositories`); `phpstan` then asks the
bridge which rules it runs and writes them as an extension host. The bridge is looked for in
`vendor/marilena/mago-phpstan-bridge` unless `--bridge` is given; without it, custom rules are left
out. The parity run compares them on their own, with the bridge's `parity.neon`, by file, line,
identifier and message. Rules on the virtual nodes the bridge does not build (`InClassNode`,
collectors…) are listed one by one.

These rules still run at PHP speed: on Kimai, Mago with the bridge on eight workers takes about as long
as PHPStan on the same rules.

### phpstan-symfony through mago-symfony

[friendsofmago/mago-symfony](https://github.com/FriendsOfMago/mago-symfony) gives Mago the types of
Symfony's container, console, forms and configuration tree, and checks what phpstan-symfony's six rules
check. When the configuration includes phpstan-symfony and the project has mago-symfony, `phpstan`
writes it as an extension host, with `symfony.containerXmlPath` as its container; without it, the
report recommends it:

```bash
composer require --dev friendsofmago/mago-symfony
```

It supports Symfony 6.4 and 7. The six rules are approximate; `tests/Fixtures/phpstan-symfony` shows
the differences:

- Services: Mago checks `get()` on Symfony's own container, not on a PSR-11 one, and reports a
  `get()` guarded by `has()`.
- Console arguments and options: Mago reads `configure()`, so it needs no `consoleApplicationLoader`,
  and also checks the projects that set none.
- Default values: Mago reports what Symfony rejects at runtime, a default on `VALUE_NONE` included,
  but not a `float` default nor the types inside an array.

On Kimai's `src/` at level 9, PHPStan with phpstan-symfony and without ignoreErrors:

| Mago | Matched | PHPStan only | Mago only | of which `non-existent-method` |
|---|---|---|---|---|
| without mago-symfony | 869 | 743 | 2577 | 687 |
| with mago-symfony | 870 | 742 | 1510 | 0 |

The gain is in the types: the `TreeBuilder` chains no longer raise an issue, and
`possible-method-access-on-null` goes from 323 to 95. Neither tool found anything for the six rules there.

### phpstan-phpunit through mago-phpunit

[friendsofmago/mago-phpunit](https://github.com/FriendsOfMago/mago-phpunit) does the same for
phpstan-phpunit, on PHPUnit 10.5 to 13: the types of mocks and assertions, and a counterpart to each of
its sixteen rules. `phpstan` writes it as an extension host when the project has it, and recommends it
otherwise:

```bash
composer require --dev friendsofmago/mago-phpunit
```

Four of the rules (`assertSame(true, …)`, `assertSame(null, …)`, `assertEquals()`, `assertEmpty()`)
are `mago lint` rules there: run `mago lint` along with `mago analyze`. What mago-phpunit checks and
PHPStan does not is turned off, as for a level; so are the rules your configuration does not run.
Leave `"phpunit"` out of `[linter] integrations`, or Mago reports the same code twice.

When PHPStan's `paths` hold the tests only, add the code they test, which PHPStan autoloads:
`--include=vendor --include=src`.

Two rules are equivalent, the others approximate; `tests/Fixtures/phpstan-phpunit` shows the
differences, and the report tells each. The main ones:

- Annotations (`@covers`, `@dataProvider`): Mago checks them on PHPUnit 10 and 11 only, as PHPUnit 12
  ignores them.
- The lint rules look at test methods only, and at literals rather than types.
- Mago reports a data provider that is not static; PHPStan does with phpstan-deprecation-rules only.

On Kimai's `tests/` at level 9 (PHPUnit 11), PHPStan with phpstan-symfony and phpstan-phpunit and
without ignoreErrors, Mago with mago-symfony:

| Mago | Matched | PHPStan only | Mago only |
|---|---|---|---|
| without mago-phpunit | 716 | 580 | 1462 |
| with mago-phpunit | 955 | 341 | 1448 |

The gain is the assertions that always pass, 296 of 339 found. In return, 57 `string|false` values,
nearly all given to `assertStringContainsString()` and its like, are no longer reported: mago-phpunit
takes the assertion to check them. The six mocked methods only PHPStan finds undefined are on
`Laminas\Ldap\Ldap`, where Mago reports the calls to `expects()` instead. mago-symfony reports 72
private services fetched in the tests, which PHPStan allows in a `KernelTestCase`: ignore
`symfony/private-service-access` in `tests/`.

### phpstan-doctrine through mago-migrate's own extension

Mago had no extension for Doctrine, so `mago-migrate` ships one, `bin/doctrine-extension`. When the
configuration includes phpstan-doctrine, `phpstan` writes it as an extension host. It reads the mapping
with the project's own Doctrine ORM, 2 or 3, as phpstan-doctrine does: through the object manager that
`doctrine.objectManagerLoader` returns, which boots the application, or else from the attributes alone.
Mappings in XML or annotations need the loader. It gives Mago:

- the entity's own repository class from `getRepository()`, and the types of the `findBy<Field>()`,
  `findOneBy<Field>()` and `countBy<Field>()` a repository answers through `__call()`;
- the properties Doctrine reads and writes itself, no longer reported as unused or uninitialised;
- seven of phpstan-doctrine's eight rules: final entities and constructors, invalid mappings, the types
  of columns and relations, the fields given to `findBy()`, `findOneBy()` and `count()`, and the DQL
  given to `createQuery()`. The last and the invalid mappings need the loader.

The extension works without a PHPStan configuration too, in any `mago.toml`:

```toml
[extension-hosts.doctrine]
command = ["php", "path/to/mago-migrate/bin/doctrine-extension"]
environment = { MAGO_MIGRATE_DOCTRINE = '{"objectManagerLoader":"tests/object-manager.php"}' }
```

`{}` stands for no settings. The others are `allowNullablePropertyForRequiredField`,
`reportUnknownTypes`, `repositoryClass` and `checkOrderByFields`.

The differences, which `tests/Fixtures/phpstan-doctrine` shows:

- The DQL a query builder builds is not checked, and the results of a query are `mixed`: Mago does not
  follow the calls on a builder, nor read the types of a query from its DQL.
- A Doctrine type of the project's own is not checked, even with a descriptor in the PHPStan
  configuration. Carbon's, Ramsey's and Symfony's identifiers are.
- Mago also reports a property typed `ArrayCollection`: Doctrine sets its own `Collection`, a
  `TypeError` at runtime.

On Kimai's `src/` at level 9 (Doctrine ORM 2), PHPStan with phpstan-doctrine and without ignoreErrors:

| Mago | Matched | PHPStan only | Mago only |
|---|---|---|---|
| without the extension | 709 | 327 | 2737 |
| with the extension | 773 | 263 | 2737 |

The gain is in the rules: 64 of the 65 mismatches between a property and its column or relation, the
last being a second report on a nullable collection. The types change nothing there: Kimai injects its
repositories. `mago analyze` takes about 1.3 s instead of 0.9 s, the application's boot included.

### dead-code-detector through mago-migrate's own extension

shipmonk/dead-code-detector reads what PHPStan's collectors gather from every file, which
mago-phpstan-bridge cannot run. `mago-migrate` ships `bin/dead-code-extension` instead, which walks Mago's
own reference graph; when the configuration includes the detector, `phpstan` writes it as an extension
host with the detector's settings. It reports the methods, constants and enum cases nothing uses, and the
properties never read or never written, dead cycles included. What tests alone use counts as dead when
`usageExcluders.tests` is on.

It knows what Symfony, Doctrine, Twig, PHPUnit, Composer's scripts, PHP and `vendor` use: services of the
compiled container, routes, listeners, commands, form data, mapped properties, lifecycle callbacks, tests
and data providers, objects given to a template, implementations of a vendor interface, `@api`.

The extension works without a PHPStan configuration too, in any `mago.toml`:

```toml
[extension-hosts.dead-code]
command = ["php", "path/to/mago-migrate/bin/dead-code-extension"]
environment = { MAGO_MIGRATE_DEAD_CODE = '{"paths":["src","tests"],"containerXmlPaths":["var/cache/dev/App_KernelDevDebugContainer.xml"]}' }
```

`{}` stands for no settings. Analyse `src` and `tests` together: Mago knows only the uses in the
`paths` it analyses. Repeat them in the `paths` setting, as the migration does: the extension then reports
nothing when Mago analyses only a part of them, with `--staged` or a path. List in `includes` what
the mago.toml's own `includes` has inside these paths.

The differences, which `tests/Fixtures/phpstan-dead-code` shows for the first three:

- Appending to a property, `$this->items[] = $item`, reads it for Mago.
- `from()` and `tryFrom()` use every case of an enum, even when given a literal value.
- Mago does not analyse a branch it finds impossible: what only such a branch uses is reported.
- The detector's providers for Laravel, Eloquent, Blade, Nette, Latte, Behat, PHPBench and phpat, and the
  project's own usage providers and excluders, have no counterpart. Nor has its automatic removal.

On Kimai's `src/` and `tests/` (1903 files), each dead member reported on its own:

| Matched | PHPStan only | Mago only |
|---|---|---|
| 217 | 2 | 7 |

The two are properties only appended to. Of the seven, six carry a `@phpstan-ignore-line` in Kimai, and
the last is a constant used in an impossible branch. `mago analyze` takes about 2.8 s instead of 0.9 s;
PHPStan takes about 10 s with the detector's rule alone and no result cache.

### What the parity run found on Kimai

Kimai's `src/` (1047 files, 8 cores) at its own level 9 and at three others, PHPStan without
extensions and without its ignoreErrors, so both tools see the same code without framework knowledge:

| Level | PHPStan errors | Matched | PHPStan only (mapped / unmapped) | Mago only | PHPStan | Mago |
|---|---|---|---|---|---|---|
| 2 | 161 | 70 | 87 / 4 | 922 | 19.3 s | 1.4–1.8 s |
| 5 | 193 | 74 | 99 / 20 | 1212 | 14.9 s | 1.2 s |
| 9 | 1357 | 972 | 333 / 52 | 2640 | 15.4 s | 1.3 s |
| 10 | 2000 | 1520 | 427 / 53 | 2092 | 12.0 s | 1.0–1.7 s |

PHPStan with an empty result cache; Mago, three runs. At level 9, matched / PHPStan only by
identifier: `argument.type` 216/21, `offsetAccess.nonOffsetAccessible` 155/9, `method.nonObject`
119/8, `return.type` 61/6, `binaryOp.invalid` 30/0, `foreach.nonIterable` 28/0, `cast.double` 26/0,
`missingType.parameter` 24/6, `missingType.iterableValue` 163/34, `generics.notGeneric` 49/48,
`class.notFound` 14/39. Missing in Mago: `cast.int` and `cast.string` of mixed (45),
`missingType.generics` (2 of 47 matched), `argument.templateType` (31). `offsetAccess.notFound`
"might not exist" (54) is a difference of inference: Mago reports a key missing from a declared
shape, not from a shape PHPStan infers from the code that builds the array.

Where Mago reports more:

- `non-existent-method` 662, all in `DependencyInjection/Configuration.php`: Symfony's config
  `TreeBuilder` chains, where Mago reports one issue per member of the union `end()` returns.
- `possible-method-access-on-null` 317: a call on a getter's result checked for null just before
  (`null !== $query->getBegin()` then `$query->getBegin()->setTime()`); PHPStan remembers the call's
  result, Mago does not.
- `mixed-*`, at level 9: PHPStan reports explicitly declared `mixed` only; Mago, as level 10, any mixed.
- `invalid-return-statement`, `less-specific-*` below level 7: Mago reports a nested union partially
  wrong (`array<Invoice|string>` for `array<Invoice>`) under its plain code.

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
| `@PSR12` | 51 | 37 | 9 | 5 |
| `@PER-CS` | 62 | 45 | 11 | 6 |
| `@Symfony` | 151 | 76 | 18 | 57 |
| `@Symfony` + `@Symfony:risky` | 191 | 79 | 22 | 90 |

`elseif` counts as equivalent through `prefer-elseif = true`, a setting that only a Mago built from
the [marilenaRM/mago](https://github.com/marilenaRM/mago) fork (branch `feat/formatter-prefer-elseif`)
knows: a released Mago refuses the generated `mago.toml` (`unknown field`) and stops. Drop the line,
or `elseif` from the configuration, to use a released Mago. The sample test of `elseif` is skipped
unless `MAGO_MIGRATE_MAGO` names such a binary.

Of the 90 missing fixers in `@Symfony` + `@Symfony:risky`, 27 rewrite docblocks or PHPUnit tests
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

## PHP_CodeSniffer

A sniff becomes `mago fmt` settings, or the `mago lint` rules that report the same code. The project's
own PHP_CodeSniffer, version 3 or 4, reads the ruleset: the standards it includes are expanded, with
their exclusions, properties and silenced messages. The built-in standards and
[slevomat/coding-standard](https://github.com/slevomat/coding-standard) are translated:

| Standard | Sniffs | Equivalent | Approximate | Missing |
|---|---|---|---|---|
| `PSR12` | 60 | 27 | 26 | 7 |
| `PEAR` | 28 | 5 | 15 | 8 |
| `Squiz` | 106 | 29 | 37 | 40 |
| `Generic` | 79 | 18 | 42 | 19 |
| `SlevomatCodingStandard` | 174 | 36 | 38 | 100 |

`Generic` and `SlevomatCodingStandard` hold sniffs that contradict each other: whole, they are not
standards to follow. When two sniffs want one setting two ways, the first wins and the report says so.

The statuses are checked on code. `tests/Fixtures/phpcs/samples.php` has a sample for every sniff of
PSR-12 and for every equivalent one. For a sniff the formatter takes over, PHP_CodeSniffer reports
the sample, and has nothing left to report once Mago formatted it; for a lint rule, both report the
same lines. A sniff is approximate as soon as ordinary code tells the two apart: its note says how. An
equivalent one may still disagree on a comment in an unusual place, such as `++ /* c */ $i`.

In PSR-12, Mago has nothing for a constant or a method without visibility
(`PSR12.Properties.ConstantVisibility`, `Squiz.Scope.MethodScope`), `else if`, the leading backslash
of `use \Foo;`, the depth of grouped imports, a byte order mark and ASP tags. Keep PHP_CodeSniffer for
those, with only those sniffs.

What the generated configuration sets beyond the sniffs:

- the `psr-12` preset, without the spaces it prints inside parentheses, `( $a + $b )`, which PSR-12's
  own sniffs refuse.
- `trailing-comma = true`: the preset removes trailing commas, on which PSR-12 has no rule. Keeping
  them, Mago rewrites 545 files of Kimai instead of 654.
- the `preserve-breaking-*` settings, as for PHP-CS-Fixer.
- `print-width` from `Generic.Files.LineLength`, 120 for PSR-12. Without that sniff it is 1000: Mago
  then breaks no line for its length.

An `<exclude-pattern>` becomes a glob, for every check or for the lint rules of one sniff. A regular
expression no glob can say is listed as not migrated, and so are the project's own sniffs. Mago does
not read `phpcs:ignore` and `phpcs:disable` comments; the report gives their Mago counterparts. For
Drupal's and CakePHP's standards it points to `drupal/mago` and `cakephp/mago-rules`.

The parity command compares the lint rules with their sniffs line by line. For the formatter, it
runs `mago fmt` on a copy of the files and gives what PHP_CodeSniffer reports before and after. A file
PHP_CodeSniffer gives up on, because a sniff crashed, is left out and counted.

### What the parity run found on Kimai

With `PSR12` on Kimai's `src/` (1095 files), which does not use this standard, no lint rule reports
anything and neither do their sniffs. For the formatter:

| Sniff | Before | After `mago fmt` |
|---|---|---|
| `Generic.Files.LineLength` | 1103 | 187 |
| `Squiz.Functions.MultiLineFunctionDeclaration` | 145 | 3 |
| `Squiz.WhiteSpace.ScopeClosingBrace` | 14 | 0 |
| `Generic.Formatting.DisallowMultipleStatements` | 13 | 0 |
| `PSR12.ControlStructures.ControlStructureSpacing` | 10 | 57 |
| `Squiz.ControlStructures.ControlSignature` | 9 | 0 |
| `PSR12.Traits.UseDeclaration` | 4 | 4 |
| `Generic.WhiteSpace.DisallowTabIndent` | 3 | 3 |
| `PSR12.Operators.OperatorSpacing` | 0 | 2 |

The long lines left are mostly comments, strings and lines ending with a comment. Mago breaks a long
condition made of one call as `if (foo(` … `)) {`, which the sniff refuses: 57 messages on 19
conditions. It rewrites 545 files (+8337/−3825 lines), as it breaks lines over 120 columns, about
which the sniff only warns; with `print-width = 1000`, 460 files (+3252/−2752).

With every Slevomat sniff but `AttributesOrder`, which needs an option, the lint rules find every line
of `DeclareStrictTypes` (1095), `FullyQualifiedGlobalFunctions` (1308), `StaticClosure` (224),
`FullyQualifiedGlobalConstants` (91), `DisallowEmpty` (83) and `StrictCall` (43), 187 of 203 for
`RequireSelfReference`, and 97 of 102 for `RequireArrowFunction`. They are weak on `UnusedUses`
(4 of 135) and `UnusedParameter` (35 of 165).

PHP_CodeSniffer checks Kimai's `src/` for PSR-12 in about 5 s, 1.5 s with 4 processes; `mago fmt --check`
and `mago lint` take about 0.1 s each.

## PHP Insights

PHP Insights runs PHP_CodeSniffer sniffs and PHP-CS-Fixer fixers, which go through the two mappings above,
and checks of its own. The project's own PHP Insights reads the configuration: the preset, `add`, `remove`,
`config` and `exclude` count as it applies them. A fixer PHP-CS-Fixer deprecated, such as `braces`, is
translated through those that replaced it.

| Preset | Checks | Equivalent | Approximate | Missing |
|---|---|---|---|---|
| `default` | 199 | 75 | 57 | 67 |
| `symfony` | 199 | 75 | 57 | 67 |

Its own checks:

| Check | Mago |
|---|---|
| `CyclomaticComplexityIsHigh`, `MethodCyclomaticComplexityIsHigh` | `cyclomatic-complexity`, approximate |
| `ForbiddenGlobals` | `no-global`, and the PHP Insights extension for the superglobals |
| `ForbiddenUsingGlobals` | `no-global` and `no-request-variable`, approximate |
| `ForbiddenDefineGlobalConstants` | `disallowed-functions` with `define`, approximate |
| `ForbiddenNormalClasses`, `ForbiddenFinalClasses`, `ForbiddenTraits`, `ForbiddenSetterSniff` | mago-migrate's PHP Insights extension |
| `ForbiddenDefineFunctions`, `ForbiddenPrivateMethods` | the same extension, approximate |
| `SyntaxCheck` | every Mago command |
| `ClassMethodAverageCyclomaticComplexityIsHigh` | nothing |
| `ForbiddenSecurityIssues` | nothing: it checks the dependencies, run `composer audit` |

The extension's worker is `vendor/bin/phpinsights-extension`: keep mago-migrate installed in the project to
use it.

- **Scores**: Mago has none, so `min-quality` and the other requirements are not migrated. A build fails on
  issues instead; `mago lint --generate-baseline` accepts those there are today.
- **`exclude`** is text looked for anywhere in a path: `config` also leaves out `src/app-config.php`. The
  generated globs do the same. They start at each checked path, as Mago matches a glob against the absolute
  path too: with `**/*var*`, a project under `/var/www` would have no file left. PHP Insights never reads
  directories named `vendor`, `test` or `tests`, `*.blade.php` and hidden files; the globs leave them out too.
  An entry starting with `./`, or an absolute path, excludes nothing in PHP Insights: the report lists them.
- **`exclude` of one check** goes to its lint rule; it may name a file in any way. The formatter and the extension check these files too.
- Checks of the project's own are listed, not migrated.

### What the parity run found on Kimai

With the `symfony` preset on Kimai's `src/` (1095 files), which does not use this tool, by line, or by file
for a check that gives no line:

| Check | Both | PHP Insights only |
|---|---|---|
| `DeclareStrictTypes` | 1095 | 0 |
| `ForbiddenSetterSniff` | 561 | 0 |
| `MethodCyclomaticComplexityIsHigh` | 331 | 2 |
| `CyclomaticComplexityIsHigh` | 305 | 43 |
| `StaticClosure` | 224 | 0 |
| `ForbiddenNormalClasses` | 138 | 0 |
| `DisallowEmpty` | 83 | 0 |
| `UnusedParameter` | 35 | 130 |
| `ForbiddenTraits` | 21 | 0 |
| `AssignmentInCondition` | 1 | 83 |

`cyclomatic-complexity` has 87 issues of its own, on methods with `??` and on closures. What Mago has
nothing for is mostly Slevomat's: Yoda comparisons (487), function length (432), type hints and doc comments.

After `mago lint --fix` and `mago fmt`, on a copy:

| Check | Before | After |
|---|---|---|
| `Generic.Files.LineLength` | 6117 | 1556 |
| `Generic.Formatting.SpaceAfterNot` | 1042 | 1 |
| `PEAR.WhiteSpace.ObjectOperatorIndent` | 663 | 0 |
| `TrailingArrayComma` | 218 | 0 |
| `braces` | 127 | 15 |
| `Generic.Arrays.ArrayIndent` | 14 | 63 |
| `Generic.WhiteSpace.ArbitraryParenthesesSpacing` | 0 | 84 |

PHP Insights limits lines to 80 characters: Mago breaks the longer ones, and rewrites 796 files. Remove
`print-width` from the generated configuration, or raise it, to change less.

## Twig-CS-Fixer

A rule becomes `mago twig:fmt`, for spacing, or the `mago twig:lint` rule that reports the same code. The
project's own Twig-CS-Fixer runs the configuration file, so its standards, its options and its finder
count as it reads them. Unless the configuration calls `allowNonFixableRules()`, Twig-CS-Fixer never runs
the rules that fix nothing: they are not migrated, and the report names them.

| Standard | Rules | Equivalent | Approximate | Missing |
|---|---|---|---|---|
| `Twig` | 11 | 0 | 11 | 0 |
| `TwigCsFixer`, the default | 22 | 1 | 13 | 8 |
| `Symfony` | 14 | 0 | 11 | 3 |

Most are approximate for one reason: Mago does not look inside the tags it does not know, such as `trans`,
`form_theme` and the project's own. `{%  trans  with {a:b}%}` stays as written.
`tests/Fixtures/twig-cs-fixer/samples.php` has, for every rule Mago takes over, templates on which both
tools agree and one that shows the difference.

Mago has nothing for:

- the text outside of Twig tags: tabs (`IndentRule`), trailing spaces, blank lines and the end of the
  file. `mago twig:fmt` never changes it, as Twig renders it.
- trailing commas, quoted hash keys and `{name}` for `{name: name}`.
- file and directory names, and undefined constants (`ValidConstantFunctionRule`).

Keep Twig-CS-Fixer for those, with only those rules.

What the generated configuration sets beyond the rules:

- `[twig.linter] version`, on which some of Mago's rules depend: the Twig version `composer.lock` holds for
  a composer.json of type `project`, else the lowest one its `require` allows, else the locked one, else the one
  Twig-CS-Fixer runs with.
- `level = "Error"` for each rule: Twig-CS-Fixer fails on what it reports, Mago's own level is often lower.
- `print-width = 1000`: Mago then breaks no line for its length. It also joins a call or a condition
  written on several lines, but not a hash or an array. At Mago's default, 120, it breaks long tags without
  adding the trailing comma Twig-CS-Fixer asks for: on Kimai, 240 findings of
  `TrailingCommaMultiLineRule` instead of 33, from 31 before.
- `excludes`, from the templates the finder leaves out. A directory is excluded whole only when the finder
  does not go into it, or when it is a link, which Mago follows and a finder does not. A finder may filter
  with any PHP code: other files it leaves out are listed by their names.

`source.paths` is shared with Mago's PHP commands: in a `mago.toml` that already has one, add the template
directories to it.

### What the parity run found on Kimai

With the `TwigCsFixer` and `Symfony` standards on Kimai's `templates/` (183 files), which does not use this
tool, by line:

| Rule | Both | Twig-CS-Fixer only | Mago only |
|---|---|---|---|
| `VariableNameRule` | 692 | 2 | 5 |
| `SingleQuoteRule` | 179 | 0 | 0 |
| `MacroArgumentNameRule` | 23 | 0 | 0 |
| `IncludeFunctionRule` | 12 | 0 | 0 |

The two are names that start with `_`, the five are macros imported under a camelCase name. For the formatter:

| Rule | Before | After `mago twig:fmt` |
|---|---|---|
| `PunctuationSpacingRule` | 69 | 0 |
| `OperatorSpacingRule` | 45 | 1 |
| `DelimiterSpacingRule` | 32 | 0 |
| `BlockNameSpacingRule` | 1 | 0 |
| `TernaryOperatorSpacingRule` | 1 | 0 |

The one left is Mago's own: it prints `user.0.name` as `user.0 .name`, which Twig reads the same. Mago rewrites 46 files (+143/−136 lines).

Of what Mago has nothing for, `HashQuoteRule` reports 458 lines, `FileNameRule` 31, `TrailingCommaMultiLineRule` 31,
`BlankEOFRule` 12, `DirectoryNameRule` 10, `TrailingSpaceRule` 5 and `EmptyLinesRule` 3.

Twig-CS-Fixer checks these templates in about 1.7 s without its cache; `mago twig:lint` and
`mago twig:fmt --check` take less than 0.1 s each.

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

## phpArkitect rules as `mago guard` rules and a plugin

The configuration is run as phpArkitect runs it: the `phparkitect.php` closure fills phpArkitect's own
`Config`, and its class sets and rules are read from there. A rule selecting its classes with a single
`ResideInOneOfTheseNamespaces` of plain namespaces, without `except()`, has its dependency expressions
translated to guard:

- `NotDependsOnTheseNamespaces` becomes `[[guard.perimeter.restrictions]]`, one per namespace denied,
  `deny-from` the selected namespaces. Its second argument, namespaces to leave out, cannot be carved
  out of a restriction: when it lies inside a denied namespace, the rule goes to the plugin.
- `DependsOnlyOnTheseNamespaces` and `NotHaveDependencyOutsideNamespace` become
  `[[guard.perimeter.rules]]`, allowlists. Mago applies the most specific rule only and denies
  everything to a namespace no rule covers, so the migration writes one rule per namespace found today
  under the selected one (phpArkitect lets each class use its own namespace), and an `@all` rule for
  every other root namespace. Two rules claiming the same namespace leave the later one to the plugin.
- PHP's own classes are permitted as `@native`, and functions and constants as `@all`: phpArkitect
  counts neither.

Everything else (structure, names, attributes, `except()`, wildcards in selectors, and every expression
that is not about dependencies) goes to an analyzer plugin, `bin/phparkitect-extension`
(`mago-migrate-phparkitect/phparkitect-rule`). It builds phpArkitect's `ClassDescription` of each class
from Mago's tree, then runs phpArkitect's own expressions on it, so the messages are phpArkitect's. For
a rule guard took, it runs the dependency expressions on what guard does not read: docblock types,
`instanceof`, `catch` and typed constants. Run both:

```bash
vendor/bin/mago guard
vendor/bin/mago analyze
```

A rule is **equivalent** when the plugin alone runs it, with expressions the fixtures under
`tests/Fixtures/phparkitect` cover, and **approximate** when guard takes part: guard also reports `use`
statements, static property reads, and the native type of a property whose `@var` docblock phpArkitect
reads in its place; and it checks every class of the Mago paths, where a class set may take fewer.
The plugin runs in PHP with phpArkitect's classes, so mago-migrate must be a dev dependency of the
project.

A `phparkitect-baseline.json` is recorded with `--output`, which runs `mago guard` once. A guard
issue all of whose violations have an entry on their own file and line goes to a loose guard baseline
(`[guard] baseline`), with the `use` statements and static property reads of that dependency in its
file. The plugin gets the entries left, copied into the `mago.toml`, and matches them as phpArkitect
does: by class and problem, the same line first. An entry whose line moved since phpArkitect wrote it
is left to the plugin: guard cannot see the plugin's violations, which may be the ones that entry
belongs to, so it keeps reporting the issue. The command warns when guard reports violations that an
entry matches by class and problem but not by line, and the migration report lists how many: run
`phparkitect prune-baseline`, which refreshes the lines without adding entries, then migrate again.
An entry without a line, which `prune-baseline` leaves so in a baseline that has none, is warned of
too: `phparkitect generate-baseline` writes the lines, though it also records the violations reported
now.
Mago keeps guard issues by file, code and message, and counts them: a further use of a baselined
class in that file is reported, and the same use by another class of the file is skipped. An issue
some of whose violations no entry takes stays reported. `parity phparkitect` applies the baseline to
both tools.

Mago names a file outside its workspace, the `mago.toml`'s directory, by its absolute path, and the
guard baseline matches that path only: neither a `../` path nor a glob does. A guard baseline for code
outside that directory works in the checkout it was recorded in only, and the command warns of it.
Put the `mago.toml` in a directory that holds the code, such as the project root.

### What the parity run found

On the fixtures, all ten rules agree: 31 findings in both tools, and one Mago-only, a static property
read. On [Sylius](https://github.com/Sylius/Sylius), a project that uses phpArkitect (3,491 files under
`src/Sylius/{Component,Bundle}`, 8 cores), its own configuration (8 rules) reports nothing in either
tool. With a stricter one (8 rules: 2 restrictions, 2 perimeter rules, 4 plugin rules, 3,491 files
checked), both tools report the same 118 findings; Mago reports 3 more, all native property types
under a generic `@var` (`PriorityQueue<…>`). phpArkitect took about 15 s, `mago guard` about 0.2 s and
`mago analyze` about 2.3 s with the plugin (0.5 s without).

## Psalm issues as `mago analyze` codes

`mago-migrate psalm` reads the `psalm.xml` as Psalm 7 does and works out, for each issue, where Psalm
fails on it: its handler, that of its parent issue (`InvalidArgument` also decides for
`PossiblyNullArgument`), or else the `errorLevel`, and the option that turns the issue on. Every issue left
becomes a Mago code or linter rule through the table of [docs/psalm.md](docs/psalm.md), with the
`[analyzer]` settings it needs. Mago's other analyzer codes are ignored.

| Psalm | Mago |
|---|---|
| `projectFiles` | `[source] paths` |
| `ignoreFiles`, `extraFiles` | `[source] includes`: read for their types, not reported on |
| `errorLevel`, `issueHandlers` | `[analyzer] ignore`, limited to paths where the handler is; `exclude` for a linter rule |
| `findUnusedCode`, `ensureOverrideAttribute`, `checkForThrowsDocblock`, `ensureArray*OffsetsExist`… | the `[analyzer]` setting their issues need |
| `ignoreExceptions` | `unchecked-exceptions`, `unchecked-exception-classes` |
| `forbiddenFunctions` | the linter's `disallowed-functions` |
| `phpVersion`, or the `composer.json`'s | `php-version` |

Limits:

- Of Psalm's issues, 93 have no Mago check, among them taint analysis, purity and part of the unused-code
  checks. The report lists those your configuration fails on.
- The table was measured on the examples of Psalm's documentation, so every translation is `approximate`:
  run `parity psalm` on your code.
- Psalm 7.48 enables plugins on its own for Symfony, Doctrine, PHPUnit, Mockery and Laravel. Mago has none
  of them; the report lists yours.
- Mago asks for `#[Override]` from PHP 8.3 only, Psalm at any `phpVersion`.
- Several issues share a Mago code, which stays on while Psalm fails on one of them. The report lists them.
- Mago cannot make an exception to an ignored path. When an issue is an error again below a suppressed
  directory, the rest of that directory is listed as it is today: migrate again when it changes.
- What a handler says of a class, method, function, property, constant or variable (`<referencedClass>`…)
  is listed, not translated, as are plugins, stubs, the baseline and the options Mago has no setting for.
- Mago ranks many of these issues as warnings, or lower, and passes with them; Psalm fails. The
  `minimum-fail-level = "Note"` of the generated configuration makes Mago fail on whatever it reports.
- `info` counts as ignored, since it does not make Psalm fail. Mago does not read `@psalm-suppress`.

On the project of `tests/Fixtures/psalm`, Mago reports what Psalm 7.48.2 fails on, line for line. That
checks the paths and the options on four issues, not the whole table.

### What the parity run found on Kimai

`parity psalm` runs Psalm without its baseline, Mago with the migrated configuration, and pairs what Psalm
fails on with Mago's issues by file and line. One Mago issue may stand for several Psalm issues on its line. An
issue Psalm reports on a declaration (`InvalidReturnType`, `MissingConstructor`…) is paired by the method or class
both messages name. What Psalm repeats for each class using a trait counts once.

Kimai has no `psalm.xml`: its `src/` (1095 files) ran with a minimal one, Psalm 7.48.2 and Mago 1.67.0, on
4 cores. "Mapped" issues have a Mago code in the table:

| Configuration | Psalm errors | Matched | Psalm only (mapped / unmapped) | Mago only | Psalm | Mago |
|---|---|---|---|---|---|---|
| level 1, PHP 8.2, unused code | 7515 | 2623 | 3282 / 1610 | 1925 | 22.1 s | 1.2 s |
| level 3, PHP 8.2 | 2479 | 680 | 1751 / 48 | 1237 | 19.6 s | 1.5 s |
| level 3, PHP 8.3 | 2479 | 2073 | 358 / 48 | 1238 | | |
| level 3, PHP 8.3, `loadLibraryPlugins="false"` | 2391 | 2186 | 197 / 8 | 1126 | | |
| level 6, PHP 8.2 | 1674 | 45 | 1586 / 43 | 933 | 20.8 s | 1.2 s |

One run each. 1393 of the errors at every level are `MissingOverrideAttribute`: all matched at PHP 8.3, none at 8.2.

- **Close at level 3** (matched / Psalm only): `PossiblyNullReference` 187/1, `PossiblyNullArrayOffset` 87/0,
  `NullableReturnStatement` 25/0, `LessSpecificReturnStatement` 24/0, `PossiblyInvalidClone` 19/0,
  `UndefinedInterfaceMethod` 18/0.
- **Not close, and why** (matched / Psalm only). No Mago setting closes these:
  - `ArgumentTypeCoercion` 3/43: Psalm wants a `non-empty-string` for `DateTimeZone` and others where Mago's
    PHP definitions say `string`.
  - `PossiblyNullArgument` 106/30: `sprintf` takes `null` for Mago, and Symfony's `getOption()` returns `mixed`.
  - `InvalidOperand` 6/30: Psalm refuses to mix `int` and `float` (`strictBinaryOperands`, on by default). Mago's
    `strict-arithmetic` is something else: on Kimai it adds 131 issues and matches none of these.
  - `UnusedProperty` 0/242, `UnusedMethod` 0/7, at level 1: to Psalm, a property only read by a method nobody calls
    is unused; Mago counts any use.
  - `MixedMethodCall` 155/691, at level 1: Psalm reports every call of a chain that starts on `mixed`.
  - `DeprecatedClass` 201/260, at level 1: Mago does not look at the class of an attribute, only at its arguments.
    `DeprecatedConstant`, `DeprecatedMethod`: nor at deprecated code using deprecated code.
- **Library plugins**: `MissingTemplateParam` (108) and `InvalidTemplateParam` (44) come from the generics their stubs
  give Symfony and Doctrine, as do most of the 22 `InvalidArgument` left; `QueryBuilderSetParameter` (39) is an
  issue of the Symfony plugin.
- **Mago only**: `non-existent-method` 671, nearly all Symfony's `TreeBuilder` chains in
  `DependencyInjection/Configuration.php`, and `possible-method-access-on-null` 234, as with PHPStan above.

## Limits

- Custom PHPMD rules (`<rule class="…">`) and rulesets outside PHPMD's own are listed, not migrated.
- Deptrac's, phpArkitect's and PHPStan's limits are listed in their sections above.
- `@SuppressWarnings(PHPMD.…)` annotations are not translated to Mago's `@mago-expect`: suppressed
  findings would show up as Mago-only in a parity run (Kimai has none, so this is untested).
- Mago enables many rules by default and `mago analyze` reports type errors PHPMD never looked for;
  the generated `mago.toml` only configures the migrated rules.
- PHP-CS-Fixer custom fixers, PHP_CodeSniffer custom sniffs, PHP Insights custom insights and Twig-CS-Fixer custom rules are listed, not migrated.
- The rule sets are expanded by the PHP-CS-Fixer mago-migrate installs. The parity command warns when
  the workspace runs another minor version, whose sets may list other fixers.
- The PHP-CS-Fixer statuses rest on PHP-CS-Fixer's own code samples, a few per fixer. A fixer can
  agree on every sample and still differ on real code: the parity run on your code is the check that
  counts.

## Development

```bash
composer install
# PHP Insights needs PHP_CodeSniffer 3; without it, its tests are skipped.
composer install --working-dir=tests/tools/phpinsights
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## License

MIT
