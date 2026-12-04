# Benchmarks

`bench/run.sh <project> <text-domain> <prefix>` times phpcs (`WordPress`, WPCS 3.4.1,
`--parallel=8`) against `mago lint` running this extension's default rules and Mago's `missing-docs` (the WordPress-Docs sniffs). Each figure is the mean of
three runs after a warm-up, on the same machine (Apple M4 MacBook Air, PHP 8.4.24, Mago 1.57.0). Both
tools run on PHP with `opcache.enable_cli=1`.

The rule sets match closely. The extension ports 183 of the 186 sniffs in the `WordPress` standard.
The three left out are `Generic.PHP.Syntax` (which runs `php -l`), `Generic.Classes.DuplicateClassName`
and `WordPress.Utils.I18nTextDomainFixer`. Mago also parses each file itself, which phpcs does not.

The bake-off covers the top 10 plugins on WordPress.org by active installs, plus WordPress core
(`src/` from [wordpress-develop](https://github.com/WordPress/wordpress-develop), text domain
`default`, prefix `wp`). WPCS ships a narrower `WordPress-Core` ruleset for core, but the table runs
the same `WordPress` comparison throughout, for consistency. `classic-editor`, next in
active-install rank, was skipped (1 PHP file after excludes) in favour of `wp-mail-smtp`, the next
plugin down the list.

| Codebase | Version | Active installs | PHP files | phpcs `WordPress` | `mago lint` + this extension | Speed-up |
|:---|:---|---:|---:|---:|---:|---:|
| WooCommerce | 11.1.2 | 7,000,000+ | 3,528 | 26.33 s | 12.64 s | 2.1× |
| WordPress core | trunk | n/a¹ | 1,868 | 18.14 s | 14.63 s | 1.2× |
| Elementor | 4.3.2 | 10,000,000+ | 1,460 | 10.61 s | 4.96 s | 2.1× |
| Google Site Kit | 1.188.0 | 5,000,000+ | 1,869 | 12.47 s | 5.40 s | 2.3× |
| Yoast SEO | 28.5 | 10,000,000+ | 1,511 | 9.72 s | 3.59 s | 2.7× |
| WPForms Lite | 2.0.2.1 | 5,000,000+ | 963 | 7.97 s | 5.32 s | 1.5× |
| LiteSpeed Cache | 7.9.1 | 7,000,000+ | 212 | 2.19 s | 2.04 s | 1.1× |
| WP Mail SMTP | 4.9.0 | 4,000,000+ | 185 | 1.79 s | 1.68 s | 1.1× |
| All-in-One WP Migration | 7.111 | 5,000,000+ | 147 | 1.56 s | 0.74 s | 2.1× |
| Contact Form 7 | 6.1.7 | 10,000,000+ | 111 | 1.15 s | 0.89 s | 1.3× |
| Akismet | 5.7.2 | 5,000,000+ | 29 | 0.70 s | 0.57 s | 1.2× |
| **Total** | | | **11,883** | **92.63 s** | **52.46 s** | **1.8×** |

¹ WordPress.org publishes active-install counts for plugins only; core has no equivalent figure.

Measured 2026-10-20 on the plugins' release zips (vendor and tests excluded) and a wordpress-develop
checkout, with `mago` at 1.57.0, this package at 1.6.0 plus the speed-ups in this release and the rules
that are on by default. phpcs suppression comments are honoured. Load average was 4–8 from background
services, so expect some noise. The mago column includes starting the PHP worker.

The speed-up is 2.1-2.7× on the large plugins (WordPress core, 1.2×, is the exception) and about even
on the small ones, where starting the worker processes is a large share of the time. The extension has
about four times as many rules as the 46 that the first bake-off (2026-10-01, 8.1×) measured, so those
figures are not comparable with these.

Full output, per-codebase mago issue counts by rule and exact reproduction commands are in
[`bench/results/2026-10-20-bakeoff.md`](../bench/results/2026-10-20-bakeoff.md). Every rule PR
re-runs the bake-off (`bench/bakeoff.sh`) and commits the per-rule counts next to it; the newest
`*-bakeoff.md` in [`bench/results/`](../bench/results/) has the current counts.

## With static analysis: phpcs + PHPStan vs `mago lint` + `mago analyze`

Projects that replace phpcs often run PHPStan too, so the bake-off also times PHPStan level 5
with [szepeviktor/phpstan-wordpress](https://github.com/szepeviktor/phpstan-wordpress) against
`mago analyze` with this package's analyzer plugin and `wordpress-analyzer.mago.toml` (the preset tuned
to roughly PHPStan level 5). PHPStan runs with `treatPhpDocTypesAsCertain: false`, as WordPress core
configures it, and its result cache is cleared before every run, since Mago keeps none. Measured
2026-12-04: Mago 1.63.0, PHPStan 2.4.0, PHP 8.4.28, same codebases (core is a newer trunk), load
average 5–10.

| Codebase | phpcs + PHPStan | `mago lint` + `mago analyze` | Speed-up |
|:---|---:|---:|---:|
| WooCommerce | 57.89 s | 14.65 s | 4.0× |
| WordPress core | 36.40 s | 15.78 s | 2.3× |
| Elementor | 21.95 s | 6.04 s | 3.6× |
| Google Site Kit | 24.74 s | 5.95 s | 4.2× |
| Yoast SEO | 19.56 s | 4.27 s | 4.6× |
| WPForms Lite | 17.69 s | 6.05 s | 2.9× |
| LiteSpeed Cache | 6.52 s | 2.74 s | 2.4× |
| WP Mail SMTP | 5.66 s | 2.13 s | 2.7× |
| All-in-One WP Migration | 4.03 s | 1.23 s | 3.3× |
| Contact Form 7 | 4.08 s | 1.30 s | 3.1× |
| Akismet | 3.38 s | 0.90 s | 3.8× |
| **Total** | **201.90 s** | **61.04 s** | **3.3×** |

`mago analyze` alone takes 9.14 s across all eleven codebases; PHPStan takes 82.37 s. About a third of
the analyze time is the hook callback check, which the worker runs on every function call.

The two analyzers don't report the same things. Across the eleven codebases PHPStan reports 25,784
issues and mago 29,265; mago flags 62 % of the lines PHPStan flags (33–86 % per codebase, 73 % on
WooCommerce), and PHPStan flags 55 % of mago's. Most of what only PHPStan reports is its own noise or
the same issue on another line (a constant `define()`d inside a function, a class missing from an
excluded `vendor/` reported on both its docblock and its use). Treat it as a replacement that needs its own baseline, not
a drop-in with the same findings. Per-codebase counts and the top codes on the lines only one of them
flags are in [`bench/results/2026-12-04-bakeoff.md`](../bench/results/2026-12-04-bakeoff.md).
