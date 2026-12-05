#!/usr/bin/env bash
# Benchmarks phpcs (WordPress) + PHPStan (level 5, phpstan-wordpress) against `mago lint` +
# `mago analyze` with this extension on a WordPress codebase.
#
#   bench/run.sh <project-dir> [<text-domain>] [<prefix>]
#
# Needs: vendor/bin/mago (composer install), php, perl, a phpcs with WPCS in $PHPCS (defaults to
# vendor/bin/phpcs of this package if installed), and a PHPStan in $PHPSTAN whose vendor/ also holds
# szepeviktor/phpstan-wordpress. Results print as a markdown table; paste them into docs/benchmarks.md.
#
# PHPStan runs at level 5 with treatPhpDocTypesAsCertain off, as WordPress core runs it and as the
# analyzer preset (wordpress-analyzer.mago.toml) approximates, with its result cache cleared before
# every run: mago keeps no cache between runs.
#
# Rule coverage: phpcs runs the full WordPress standard (WPCS 3.4.1, 186 sniffs), and the mago side
# runs the extension's default rules, which port 183 of those sniffs. The three left out are
# Generic.PHP.Syntax (php -l), Generic.Classes.DuplicateClassName and WordPress.Utils.I18nTextDomainFixer.
# Both run on PHP with opcache.enable_cli=1 (the worker command and phpcs alike), so neither tool
# pays for compiling its scripts on every run.
set -euo pipefail

[[ $# -ge 1 ]] || { echo "usage: bench/run.sh <project-dir> [<text-domain>] [<prefix>]" >&2; exit 1; }

project=$(cd "$1" && pwd -P)
domain=${2:-}
prefix=${3:-}
here=$(cd "$(dirname "$0")/.." && pwd -P)
mago=${MAGO:-$here/vendor/bin/mago}
phpcs=${PHPCS:-$here/vendor/bin/phpcs}
phpstan=${PHPSTAN:?set PHPSTAN to a phpstan binary installed next to szepeviktor/phpstan-wordpress}
source "$here/bench/lib.sh"

[[ -x "$mago" ]] || { echo "mago not found or not executable: $mago" >&2; exit 1; }
[[ -x "$phpcs" ]] || { echo "phpcs not found or not executable: $phpcs" >&2; exit 1; }
[[ -x "$phpstan" ]] || { echo "phpstan not found or not executable: $phpstan" >&2; exit 1; }
phpstan_wordpress=$(dirname "$phpstan")/../szepeviktor/phpstan-wordpress/extension.neon
[[ -f "$phpstan_wordpress" ]] || { echo "phpstan-wordpress not found: $phpstan_wordpress" >&2; exit 1; }
# Absolute, since phpstan.neon (in a temp dir) resolves includes relative to itself.
phpstan_wordpress=$(cd "$(dirname "$phpstan_wordpress")" && pwd -P)/extension.neon

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# PHP writes the configs so every value is escaped by a real encoder.
write_configs "$project" "$here/resources/worker.php" "$domain" "$prefix" "$work"
# shellcheck disable=SC2016 # the single-quoted $ are PHP variables, not shell ones
php -r '
[, $domain, $prefix, $work, $project, $extension] = $argv;
$xml = fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_XML1);

file_put_contents("$work/phpcs.xml", <<<XML
<?xml version="1.0"?>
<ruleset name="bench">
  <rule ref="WordPress"/>
  <rule ref="WordPress.WP.I18n"><properties><property name="text_domain" type="array"><element value="{$xml($domain)}"/></property></properties></rule>
  <rule ref="WordPress.NamingConventions.PrefixAllGlobals"><properties><property name="prefixes" type="array"><element value="{$xml($prefix)}"/></property></properties></rule>
</ruleset>

XML);

$neon = fn (string $value): string => json_encode($value, JSON_UNESCAPED_SLASHES);
file_put_contents("$work/phpstan.neon", <<<NEON
includes:
    - {$neon($extension)}
parameters:
    level: 5
    phpVersion: 80200
    # As WordPress core configures it (tests/phpstan/base.neon), and as the analyzer preset does.
    treatPhpDocTypesAsCertain: false
    tmpDir: {$neon("$work/phpstan-tmp")}
    paths:
        - {$neon($project)}
    excludePaths:
        analyseAndScan:
            - "*/vendor/*"
            - "*/vendor_prefixed/*"
            - "*/node_modules/*"
            - "*/tests/*"

NEON);
' "$domain" "$prefix" "$work" "$project" "$phpstan_wordpress"

# The worker discovers composer.json via getcwd(), so mago must run from $work.
run_lint() { (cd "$work" && "$mago" --config "$work/mago.toml" lint --only "$codes" --reporting-format code-count); }
run_analyze() { (cd "$work" && "$mago" --config "$work/mago.toml" analyze --reporting-format json); }
run_phpstan() {
    # `|| return`: run_checked calls this in an `||` context, where set -e doesn't apply.
    "$phpstan" clear-result-cache -c "$work/phpstan.neon" > /dev/null || return
    "$phpstan" analyse -c "$work/phpstan.neon" --no-progress --error-format=json --memory-limit=8G
}
run_phpcs() {
    php -d opcache.enable_cli=1 "$phpcs" --standard="$work/phpcs.xml" --extensions=php \
        --ignore='*/vendor/*,*/vendor_prefixed/*,*/node_modules/*,*/tests/*' \
        --parallel=8 -d memory_limit=2G --report=summary "$project"
}

# Exit status alone doesn't prove a clean run: phpcs exits 2 both when it found fixable
# violations and on some runtime errors, and mago and PHPStan exit 1 for findings even if a worker died.
# So each tool gets its highest acceptable status plus a pattern its findings report always prints;
# a run that exceeds the status, lacks the report, or shows a crash message fails the script.
# The patterns are case-insensitive heuristics (neither tool's wording is a stable contract; mago
# prints "Error[" but "warning["), not a parse.
# Output goes to files rather than a captured variable, so timed runs pay no subshell; stdout stays
# apart (out.<tool>) so the JSON reports parse.
run_checked() { # tool (lint|analyze|phpcs|phpstan): runs run_<tool>
    local tool=$1 status=0 max report crash
    local mago_crash='extension host|worker (crashed|panicked|failed|exited unexpectedly)'
    case $tool in
        lint) max=1 report='^(error|warning|help|note)\[|No issues found' crash=$mago_crash ;;
        analyze) max=1 report='"issues"' crash=$mago_crash ;;
        phpcs) max=2 report='PHP CODE SNIFFER REPORT SUMMARY'
               crash='PHP Fatal error|Uncaught (Error|Exception)|^ERROR: ' ;;
        phpstan) max=1 report='"totals"' crash='PHP Fatal error|Allowed memory size|Internal error|Child process error' ;;
    esac
    "run_$tool" > "$work/out.$tool" 2> "$work/err.$tool" || status=$?
    if (( status > max )) || { (( status > 0 )) && ! grep -qiE "$report" "$work/out.$tool" "$work/err.$tool"; } \
        || grep -qiE "$crash" "$work/out.$tool" "$work/err.$tool"; then
        echo "error: $tool exited with status $status:" >&2
        cat "$work/err.$tool" "$work/out.$tool" >&2
        exit 1
    fi
}

files=$(find "$project" -name '*.php' -not -path '*/vendor/*' -not -path '*/vendor_prefixed/*' -not -path '*/node_modules/*' -not -path '*/tests/*' | wc -l | tr -d ' ')
version_of() { # binary; prints the last line of its --version output, or fails the script
    local out
    out=$("$1" --version 2>&1) || { echo "error: $1 --version failed: $out" >&2; exit 1; }
    echo "${out##*$'\n'}"
}
mago_version=$(version_of "$mago")
phpcs_version=$(version_of "$phpcs")
phpstan_version=$(version_of "$phpstan")

echo "## $(basename "$project") ($files PHP files)"
echo
echo "$mago_version / $phpcs_version / $phpstan_version"
echo
echo "mago issue counts by rule:"
run_checked lint
cat "$work/out.lint"
echo
run_checked analyze
run_checked phpstan
# KEEP_REPORTS=<prefix> keeps both JSON reports as <prefix>.mago.json and <prefix>.phpstan.json,
# copied first so a failed comparison keeps them too.
if [[ -n ${KEEP_REPORTS:-} ]]; then
    cp "$work/out.analyze" "$KEEP_REPORTS.mago.json"
    cp "$work/out.phpstan" "$KEEP_REPORTS.phpstan.json"
fi
php "$here/bench/analyzer-parity.php" "$work/out.analyze" "$work/out.phpstan"
echo

# Mean of 3 timed runs after 1 warm-up (hyperfine hangs on mago's worker protocol). Each
# run is re-checked so a crash mid-benchmark fails the script instead of skewing the mean.
timed() { # label, tool
    local name=$1 tool=$2 total=0 t0 t1
    run_checked "$tool"
    for _ in 1 2 3; do
        t0=$(perl -MTime::HiRes=time -e 'printf "%.3f", time')
        run_checked "$tool"
        t1=$(perl -MTime::HiRes=time -e 'printf "%.3f", time')
        total=$(perl -e "print $total + ($t1 - $t0)")
    done
    perl -e "printf \"| %s | %.2f s |\n\", '$name', $total / 3"
}
echo "| Tool | Mean of 3 runs |"
echo "|:---|---:|"
timed "phpcs WordPress (WPCS 3.4.1, --parallel=8)" phpcs
timed "PHPStan level 5 + phpstan-wordpress" phpstan
timed "mago lint + mago-wordpress" lint
timed "mago analyze + mago-wordpress" analyze
