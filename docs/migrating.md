# Migrating from phpcs and PHPStan

For the whole switch (baseline, CI, hooks, formatting), see [Adopting](adopting.md).

`vendor/bin/mago-wordpress migrate` reads `phpcs.xml` (or `.phpcs.xml`, `phpcs.xml.dist`,
`.phpcs.xml.dist`, or a path you pass). It prints the `mago.toml` and composer.json
`extra.mago-wordpress` block that reproduce it, then everything it could not migrate and why.

`--write` saves both next to the ruleset. It merges into composer.json, keeping its indentation, and
refuses to replace an existing `mago.toml` without `--force`.

```sh
vendor/bin/mago-wordpress migrate            # dry run
vendor/bin/mago-wordpress migrate --write
```

## What it maps

| phpcs.xml | Becomes |
|:---|:---|
| `<file>` | `[source] paths` (`vendor/*` is excluded when the whole project is listed) |
| `<exclude-pattern>` | `[source] excludes`, translated to a glob; a pattern a glob cannot express (lookarounds, alternation, classes) is listed for you to handle |
| `<rule ref="WordPress-Core">` / `WordPress-Extra` | `extends` of `wordpress-core.mago.toml` / `wordpress-extra.mago.toml`, which turn off what that standard leaves out; only the ruleset's own exclusions are written out. `WordPress` (or a custom standard) extends `wordpress.mago.toml` |
| a sniff the standard leaves out, named again (`<rule ref="WordPress-Core"/>` plus `<rule ref="WordPress.Security.EscapeOutput"/>`) | `extends` of `wordpress.mago.toml` with `exclude-patterns: "*"` for the extension sniffs the standard leaves out and `enabled = false` for the Mago core rules whose sniffs it leaves out, so the re-included sniff runs |
| `<exclude name="WordPress...">`, `<severity>0</severity>` | the same, for that code |
| `<exclude-pattern>` inside `<rule ref="WordPress...">` | `exclude-patterns` for this package's rules; `exclude` on a Mago core rule when the ref is the whole sniff |
| `<type>` on a whole sniff ported by a Mago core rule | `level` on that rule |
| `<type>` on a whole sniff ported by this package's rules | `levels` in `extra.mago-wordpress` |
| `<rule ref="./other.xml"/>` (a path to a ruleset file that exists) | the file is loaded and merged, as phpcs does; its refs resolve relative to it, and a cycle is cut. Settings in `phpcs.xml` that the worker falls back to follow it too |
| `Generic.Metrics.CyclomaticComplexity` (`complexity`) | `cyclomatic-complexity` with `threshold` and `method-threshold` set to it, level `warning`; Mago counts `&&`/`\|\|`, phpcs does not |
| `Generic.Metrics.NestingLevel` (`nestingLevel`) | `excessive-nesting` `threshold = nestingLevel + 1` (measured: Mago counts the function body as level 1) |
| `Squiz.Commenting.{Function,Class,Variable}Comment.Missing` | `missing-docs` with `functions`/`methods`, `classes` or `properties` on, level `error` |
| WPCS properties | the matching `extra.mago-wordpress` setting |
| `<config name="minimum_wp_version">` | `minimum-wp-version` |

## What it lists as not migrated

- `<type>` on a single message code (a Mago rule has one level).
- Exclusions of a message code that only a Mago core rule ports (core rules have no message codes).
- `<include-pattern>`.
- `type="relative"` patterns inside a rule.
- Properties with no setting (`exclude` on a sniff only a Mago core rule ports, ...).
- Custom or third-party standards (`WooCommerce-Core`, `Jetpack`). Their contents are not followed,
  so every extension rule stays on.
- Non-WordPress sniffs. See [Generic sniffs](wpcs-coverage.md#generic-sniffs) for the Mago rules
  that cover some.
- `PHPCompatibility` and `testVersion` (PHP 8.1+ target).
- `absoluteComplexity` and `absoluteNestingLevel`.
- `<arg>` and `<ini>`.

Each rule reports at the level WPCS gives its sniff.
`mago lint` exits non-zero only on errors. phpcs also failed on warnings, so if your hook relied on
that, pass `--minimum-fail-level warning`. `phpcs -n` (no warnings) corresponds to
`--minimum-report-level error`. Where a WPCS sniff reports both errors and warnings, its rule uses
one level for all of them, as listed in [Rules](rules.md). For example, `TypeCasts.BinaryFound`
is an error here and a warning in WPCS.

It ends with how to replace a phpcs hook: `mago lint --minimum-fail-level warning` to fail on
warnings, `--reporting-format short` for `phpcs --report=emacs`-style lines. It then says what to do
with existing `phpcs:ignore` comments: run `mago-wordpress convert-comments` (below), and exclude
`phpcs:ignoreFile` files in the config.

Inline `// phpcs:set` comments are not read.

## PHPStan configs

When a PHPStan config (the one the installed PHPStan would pick: `.phpstan.neon`, `phpstan.neon`,
then the `.dist` names; before PHPStan 1.12.1, only the names without a leading dot) sits next to the ruleset, `migrate`
converts it into the same `mago.toml`; pass a `.neon` file to convert one on its own. It needs
PHPStan 1.10.36 or later installed (`vendor/bin/phpstan` in the project or a parent directory) and reads the
configuration through `phpstan dump-parameters`, so includes, baselines and
`%currentWorkingDirectory%` resolve as PHPStan sees them when run from the directory with
`vendor/bin/phpstan`, where the dump runs. If you run PHPStan from a subdirectory instead, check the
migrated `paths` against it. A config without a ruleset writes only `mago.toml`, in that
directory (which may be above the `.neon`), and leaves composer.json alone. That command runs the config's bootstrap
files, even without `--write`, so migrate only projects you trust. If the dump fails (or PHPStan isn't
installed), nothing is written. Settings equal to PHPStan's defaults, and
its installed extensions', are left out, except `paths`, `fileExtensions`, `treatPhpDocTypesAsCertain` and the `check*` flags in the
table below, which are kept even when an extension sets them (its `checkUninitializedProperties: true`
becomes `check-property-initialization = true`). A `scanFiles` or other entry an installed extension
also adds is left out with the defaults. An
identifier-only `ignoreErrors` entry identical to one an installed extension adds is left out with the
defaults, without a warning: check your config for those and add their Mago ignores by hand.

| phpstan.neon | Becomes |
|:---|:---|
| `level` up to 6 with `treatPhpDocTypesAsCertain: false`, and neither `checkExplicitMixed` nor `checkImplicitMixed` on | `extends` of `wordpress-analyzer.mago.toml` too, from the directory the lint preset is extended from |
| another `level`, or docblock types certain (PHPStan's default) | the analyzer preset's ignore groups that still apply, written out, since a config can't take back what an extended one ignores |
| `paths` | `[source] paths`, unless the ruleset set them (a difference is listed) |
| `excludePaths` (`analyseAndScan`, or a plain list) | `[analyzer] excludes`, with `{` and `}` matched literally, as PHPStan does |
| `scanFiles`, `scanDirectories`, `bootstrapFiles` | `[source] includes` (read for symbols; Mago never runs them); entries under an analyzed path are left out, as they're read anyway, unless their extension isn't one Mago reads there |
| `stubFiles` | `[source] patches`, listed too: Mago patches only declarations it doesn't analyze, and matches parameters by name |
| `fileExtensions` | `[source] extensions` (an empty list is listed) |
| `phpVersion` | `php-version` (the minimum, for a range) |
| `checkUninitializedProperties` | `check-property-initialization` |
| `checkFunctionNameCase`, `checkInternalClassCaseSensitivity` | `check-name-casing`, which checks both, so a pair that differs is listed |
| `checkExplicitMixed`, `checkImplicitMixed` | the levels 9-10 (`mixed`) group is left out, so `mixed` misuse is reported at any level, as PHPStan does with them on (below level 7, the preset still ignores `less-specific-argument`, which covers some of it); turned off at level 9 or 10, the group stays ignored. Mago checks both kinds together, so a pair that differs is listed |
| `ignoreErrors` with an `identifier` and no `message` | `[analyzer] ignore` of the Mago codes that report the same issues, `in` its paths |

Listed as not migrated: `ignoreErrors` matching a message (`message`, `messages`, `rawMessage`,
`rawMessages`; baselines are these too) or limited by `count` (the config then sets `[analyzer] baseline = "analyzer-baseline.toml"`; run `vendor/bin/mago analyze
--generate-baseline` once it is in place. It records every issue Mago reports then, not only those
entries', so review the file, and list what it hides with `vendor/bin/mago analyze --ignore-baseline`), `excludePaths.analyse` (Mago's excludes would drop the symbols too),
scanned files a phpcs exclusion or an `excludePaths` entry drops, `excludePaths` patterns without a `*` (Mago would read them as paths), `ignoreErrors` paths naming the
project root or outside it or containing `/**/`, absolute `excludePaths` patterns that start with `*`, `?` or `[` once made relative, `fileExtensions` when the ruleset sets the paths (`[source] extensions` would change what is linted), identifiers with no known Mago code, level 6's
missing-type checks (Mago's `check-missing-type-hints` wants native types), levels below 5,
`dynamicConstantNames`, `universalObjectCratesClasses`, early-terminating calls, and custom rules and
extensions.

Converted with a warning: `excludePaths` and `ignoreErrors` paths when the ruleset sets `case-insensitive`
globs (Mago then matches them case-insensitively too), and identifiers whose Mago codes also report other
identifiers (the ignore hides those too).

Mago has one analyzer config per project. A project that ran PHPStan per directory at different
levels converts each config on its own and merges them, scoping ignore entries with `in`. A config
whose output extends `wordpress-analyzer.mago.toml` ignores those codes everywhere: copy the preset's
ignore entries in, scoped with `in`, and drop it from `extends` (keep the lint preset).

## Converting phpcs comments to Mago pragmas

This package's rules honour `phpcs:ignore` comments, but Mago core rules (`constant-name` and the other core rules that cover generic sniffs) never do, and a phpcs comment never reports as
stale. `vendor/bin/mago-wordpress convert-comments` rewrites them as `@mago-expect` pragmas:

```sh
vendor/bin/mago-wordpress convert-comments [<path>...]   # dry run: one line per comment
vendor/bin/mago-wordpress convert-comments --write
```

It runs `mago lint` with phpcs comments honoured and with them ignored, and converts each comment
from the issues it actually suppressed, not from the sniff name (a message code such as
`ValidatedSanitizedInput.MissingUnslash` covers only those reports of the rule; it never covers a
Mago core rule, which has no message codes):

- `phpcs:ignore` becomes `// @mago-expect lint:<rule>(N) -- <reason>`, with a count when the
  statement has more than one issue and one code per rule. A comment that covers nothing keeps its
  reason as a plain comment, or is dropped when it has none. In inline HTML the pragma gets a
  three-line `<?php` block, because a one-line block does not reach the HTML after it.
- A `phpcs:disable` … `phpcs:enable` region gets a pragma before each statement in it that has
  issues, or, when that would be several pragmas and the region holds all of the function's issues
  of those rules, one in the function's docblock. A `phpcs:disable` without a `phpcs:enable` runs
  to the end of the file and is converted the same way: one docblock pragma per function it
  covers whole, a pragma per statement elsewhere.
- `phpcs:ignoreFile` and the legacy `@codingStandardsIgnore*` comments are listed, not converted:
  Mago has no file-level pragma. Exclude such a file in `mago.toml` instead.
- An existing `@mago-expect` or `@mago-ignore` naming a Mago core rule this package replaces
  (`no-unescaped-output`, `validated-sanitized-input`, `nonce-verification`, `use-wp-functions`,
  `prepared-sql`, `no-direct-db-query`, `no-db-schema-change`, `require-preg-quote-delimiter`,
  `array-style`, `no-shorthand-ternary`, `no-redundant-final`, `no-redundant-string-concat`, `prefer-while-loop`) is
  retargeted to the `wordpress/*` or `generic/*` rule and recounted.
- `@phpstan-ignore-line`, `@phpstan-ignore-next-line` and `@phpstan-ignore <identifiers> (<reason>)`,
  which Mago doesn't read, become `@mago-expect analysis:<code>` for the issues one `mago analyze` run
  reports on the line they cover (`@phpstan-ignore` covers the next line when alone on its line). When
  every listed identifier has a known Mago code (the [PHPStan configs](#phpstan-configs) map), only
  those codes are taken. One that covers nothing is dropped, as above; `--write` re-runs `mago
  analyze` and fails on any analysis pragma left unfulfilled.

`--write` then lints again with phpcs comments ignored and compares with the first run that honoured
them. When every file has the same issues and no pragma is unfulfilled, it says to set
`"honor-phpcs-comments": false`, so Mago's `unfulfilled-expect` warnings catch stale suppressions
from then on. Otherwise it lists each file and rule a phpcs comment still suppresses, exits 1 and
says to keep the setting on until those comments are replaced by hand.

The layout rules treat a `@mago-expect` or `@mago-ignore` comment as phpcs treats a `phpcs:ignore`
comment: not as content. So `function f() { // @mago-expect ...` stays as clean as the
`phpcs:ignore` it replaced. Dropping a comment, or keeping its reason as a plain comment, can still
change what a sniff sees. For example, a `// phpcs:enable` between a docblock and its function hides
the docblock from `generic/function-comment`, and a plain comment counts for `generic/inline-comment`.
`--write` lists such lines like any other difference. On wordpress-develop's `src/`, 7 of its phpcs
comments are like this.

On bcap_website's 67 phpcs comments: 44 converted, 8 regions (16 comments),
6 kept as plain comments, 1 dropped, and zero `unfulfilled-expect` afterwards.

## Results on real rulesets

- **wordpress-develop** (`WordPress-Core`): 54 of 55 path exclusions migrate, and every rule this
  package ports then reports the same count as phpcs. 16 items are listed as not migrated.
- **WooCommerce** (`WooCommerce-Core`): exclusions, text domain and custom capabilities migrate.
  On the 11.1.1 release, `wordpress/file-name` drops from 4,536 to 691 reports and
  `wordpress/capabilities` from 189 to 0.
