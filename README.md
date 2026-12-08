# mago-wordpress

[![CI](https://github.com/rlorenzo/mago-wordpress/actions/workflows/ci.yml/badge.svg)](https://github.com/rlorenzo/mago-wordpress/actions/workflows/ci.yml)
[![Packagist version](https://img.shields.io/packagist/v/rlorenzo/mago-wordpress)](https://packagist.org/packages/rlorenzo/mago-wordpress)
[![Packagist downloads](https://img.shields.io/packagist/dt/rlorenzo/mago-wordpress)](https://packagist.org/packages/rlorenzo/mago-wordpress)
[![PHP 8.1+](https://img.shields.io/badge/php-%5E8.1-777bb4)](composer.json)
[![Mago 1.61+](https://img.shields.io/badge/mago-%5E1.61-0f766e)](https://github.com/carthage-software/mago)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

WordPress Coding Standards for [Mago](https://github.com/carthage-software/mago). This extension
ports the WPCS lint sniffs to Mago's linter, so a plugin or theme lints faster than it does under
phpcs, and adds most of [phpstan-wordpress](https://github.com/szepeviktor/phpstan-wordpress)'s checks
to `mago analyze` ([Static analysis](#static-analysis)). Coming from phpcs or PHPStan, one command
converts your config ([Migrate](#migrate-from-phpcs-and-phpstan)).

## Set up with an AI coding agent

Paste this into Claude Code, Codex, Cursor or another agent, from your project's root:

```text
Set up mago-wordpress in this project, migrating any phpcs and PHPStan config.
Follow https://raw.githubusercontent.com/rlorenzo/mago-wordpress/main/llms.txt
```

[`llms.txt`](llms.txt) lists the steps and links every doc as raw Markdown.

## About 2× faster than phpcs on large plugins

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/benchmarks-dark.svg">
  <img alt="Bar chart: phpcs WordPress vs mago + mago-wordpress lint time on the top 10 WordPress.org plugins by active installs and WordPress core, from WooCommerce (26.33 s vs 12.64 s) down to Akismet (0.70 s vs 0.57 s)" src="docs/benchmarks-light.svg" width="800">
</picture>

1.8× faster overall on the top 10 WordPress.org plugins plus WordPress core: about 2–2.7× on the large plugins, about even on the small ones. Method and numbers:
[Benchmarks](docs/benchmarks.md). With static analysis added (phpcs + PHPStan level 5 vs `mago lint` +
`mago analyze`), the same codebases run 3.3× faster.

## Install

```shell
composer require --dev carthage-software/mago rlorenzo/mago-wordpress
```

```toml
# mago.toml
extends = "vendor/rlorenzo/mago-wordpress/wordpress-extra.mago.toml"
```

Pick the preset that matches the phpcs standard you used. If you're not sure, use
`wordpress-extra.mago.toml`: `WordPress-Extra` is what most plugins and themes run.

| phpcs `--standard` | Preset |
|:---|:---|
| `WordPress-Core` | `wordpress-core.mago.toml` |
| `WordPress-Extra` | `wordpress-extra.mago.toml` |
| `WordPress` (Core + Docs + Extra + the database and input sniffs) | `wordpress.mago.toml` |

Run `mago lint`. Each preset reports what its standard reports: the rules for sniffs outside it
are off, and so are Mago's own rules that no WPCS sniff runs (`strict-types`, `no-isset`,
`cyclomatic-complexity` and the like), so a project that was clean under phpcs starts clean.
All three include a WordPress formatter preset.

The worker runs as PHP inside your project and loads its Composer autoloader, like PHPUnit or
PHPStan, so only lint projects you trust.

## Configure

Settings go in `composer.json`:

```json
{
  "extra": {
    "mago-wordpress": {
      "text-domains": ["my-plugin"],
      "prefixes": ["myplugin"],
      "minimum-wp-version": "6.4"
    }
  }
}
```

- **Already using phpcs?** Without this block, the same settings and exclusions are read from your
  `phpcs.xml`.
- **Existing `phpcs:ignore` and `phpcs:disable` comments still work.**
- **Turn a rule off** with `exclude-patterns`, under its WPCS code. `[linter.rules]` doesn't accept
  `wordpress/*` codes.

All settings: [Configuration](docs/configuration.md).

## Migrate from phpcs and PHPStan

```sh
vendor/bin/mago-wordpress migrate                   # print the mago.toml and composer.json settings
vendor/bin/mago-wordpress migrate --write           # save them
vendor/bin/mago-wordpress convert-comments --write  # phpcs:ignore and @phpstan-ignore to Mago pragmas
```

`migrate` reads `phpcs.xml`, `phpstan.neon`, or both, from the current directory or a path you pass. The phpcs
standard picks the lint preset; the PHPStan level picks which of the analyzer preset's ignores still
apply, and `ignoreErrors` identifiers become `[analyzer] ignore` entries. It lists anything it couldn't
carry over. Reading `phpstan.neon` needs PHPStan installed and runs the config's bootstrap files, so
migrate only projects you trust.

`convert-comments` rewrites `phpcs:ignore`/`phpcs:disable` and `@phpstan-ignore*` comments as
`@mago-expect` pragmas, from the issues each one actually suppresses. Existing `phpcs:ignore`
comments keep working until then, for this package's rules.

Each rule reports at WPCS's level, and `mago lint` fails only on errors. phpcs also failed on
warnings, so pass `--minimum-fail-level warning` to keep that. `phpcs -n` corresponds to
`--minimum-report-level error`. PHPStan's `analyse` becomes `mago analyze`.

Details: [Migrating from phpcs and PHPStan](docs/migrating.md). The whole switch, with baseline, CI,
hooks and formatting: [Adopting](docs/adopting.md).

## Format

```sh
vendor/bin/mago-wordpress format          # format
vendor/bin/mago-wordpress format --check  # CI: fail with a diff if anything would change
```

The layout sniffs are lint rules too: `mago lint` reports them and `mago lint --fix` fixes them.
`mago format` alone can't add the spaces WordPress puts inside call, declaration and control-structure parentheses, so don't use it (or an
editor's Mago format-on-save) on WordPress code: `mago-wordpress format` runs it and then the fixes
that restore WordPress's layout, and leaves a file as it was if formatting would raise the number of findings of any rule.
See [Formatting](docs/formatting.md).

## Static analysis

`mago analyze` gets the WordPress functions and classes from
[php-stubs/wordpress-stubs](https://github.com/php-stubs/wordpress-stubs) and the constants WordPress
defines at runtime (`ABSPATH`, `WP_DEBUG`, `HOUR_IN_SECONDS`, `ARRAY_A`, ...), with no `includes` entry:
the extension's analyzer plugin adds them. `WP_DEBUG` and the other constants a site configures are
typed `bool`/`string`/`int`, not their example values.

The plugin also checks `add_action()` and `add_filter()` callbacks, as phpstan-wordpress does: the
callback's parameter count against `$accepted_args`, and that an action callback returns nothing and a
filter callback returns a value. It reports the WordPress constants a function replaces (`DOING_AJAX`
for `wp_doing_ajax()`, `WP_CONTENT_URL` for `content_url()`, and 30 more) as
`rlorenzo/mago-wordpress/wp-constant-fetch`, with phpstan-wordpress's list and messages.
And it checks the docblock before `apply_filters()` and `do_action()`: one `@param` per argument after the
hook name (`hook-docs-param-count`), each parseable and not named `$this` (`hook-docs-param-syntax`).
The test suite's `assertWPError()` and `assertNotWPError()` narrow their argument, and
`IXR_Server::output()` never returns. `esc_sql()` returns its argument's shape (a string for a string),
`shortcode_atts()` the defaults' keys, and `wp_parse_args()` array arguments merged over the defaults.

Without a PHPStan config to [migrate](#migrate-from-phpcs-and-phpstan), extend
`wordpress-analyzer.mago.toml` yourself. It ignores what PHPStan reports only at
level 7 and above (`mixed`, nullable and partly wrong union types), grouped by level so you can tighten it,
the checks that trust docblock types (as WordPress core's own PHPStan setup does), and the checks PHPStan
doesn't make at all:

```toml
extends = [
    "vendor/rlorenzo/mago-wordpress/wordpress.mago.toml",
    "vendor/rlorenzo/mago-wordpress/wordpress-analyzer.mago.toml",
]
```

The rest of szepeviktor/phpstan-wordpress (the hook docblock's `@param` types against the arguments,
`apply_filters()` typing, and `shortcode_atts()`/`wp_parse_args()` shapes it derives from known
attributes, objects or query strings) is not ported yet. The first two need Mago's extension SDK to
expose the call's docblock and resolve PHPDoc types
([carthage-software/mago#2976](https://github.com/carthage-software/mago/issues/2976)).

## Docs

- [Rules](docs/rules.md): every rule with its level and autofix.
- [Configuration](docs/configuration.md): every setting, the `phpcs.xml` fallback and suppression comments.
- [Formatting](docs/formatting.md): the preset and what still differs from WPCS.
- [Migrating from phpcs and PHPStan](docs/migrating.md): what `migrate` converts and what it can't.
- [Adopting](docs/adopting.md): moving a phpcs project over, step by step, with CI and hooks.
- [WPCS coverage](docs/wpcs-coverage.md): Mago's own WordPress rules, `WordPress-Docs`, the generic sniffs, and what isn't ported.
- [Benchmarks](docs/benchmarks.md): method and full results.

## Development

```shell
composer install   # also points git at .githooks (pre-commit runs `just check`)
just check         # composer validate, format-check, PHPUnit, mago lint + analyze, corpus
```

Rule tests run a real Mago worker against `tests/corpus/rules/<rule>/`. Each expected report is
marked with `// @mago-expect lint:wordpress/<rule>` on the line before it, and any report without
a matching expectation fails. CI runs `just check` on PHP 8.1, 8.4 and 8.5.

## Credits

Generic syntax helpers are adapted from [amateescu/mago-drupal](https://github.com/amateescu/mago-drupal)
(MIT) and the rule data from [WordPress Coding Standards](https://github.com/WordPress/WordPress-Coding-Standards)
(MIT); see `NOTICE.md`. The rules were first written in Rust for the Mago fork at
[rlorenzo/mago](https://github.com/rlorenzo/mago) and ported here after Mago gained worker extensions.
