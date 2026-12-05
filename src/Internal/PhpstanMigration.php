<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Internal;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

use function array_diff;
use function array_filter;
use function array_intersect;
use function array_is_list;
use function array_map;
use function array_merge;
use function array_pop;
use function array_unique;
use function array_values;
use function arsort;
use function basename;
use function bin2hex;
use function count;
use function dirname;
use function end;
use function explode;
use function fclose;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function fnmatch;
use function implode;
use function in_array;
use function intdiv;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function ltrim;
use function mkdir;
use function pathinfo;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function preg_replace_callback;
use function proc_close;
use function proc_open;
use function random_bytes;
use function rewind;
use function rmdir;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function stream_get_contents;
use function strlen;
use function strpos;
use function substr;
use function sys_get_temp_dir;
use function tmpfile;
use function trim;
use function unlink;
use function version_compare;

use const ARRAY_FILTER_USE_KEY;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_BINARY;

/**
 * Turns a PHPStan configuration into `mago analyze` settings for `mago-wordpress migrate`. PHPStan
 * resolves the configuration itself (`phpstan dump-parameters --json`), so includes, baselines and
 * `%currentWorkingDirectory%` come out as it sees them.
 *
 * `level` and `treatPhpDocTypesAsCertain` pick the groups of wordpress-analyzer.mago.toml's ignore
 * list to keep. At level 5 or 6 with docblock types not certain (WordPress core's settings) that is
 * the whole preset, so the result extends it; otherwise the kept groups are written out, since a
 * config can't remove what an extended one ignores. `ignoreErrors` entries naming an identifier,
 * without a message, become ignored Mago codes (scoped with `in` to their paths). The rest are
 * listed as not migrated.
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 */
final class PhpstanMigration
{
    /** In PHPStan's discovery order. */
    public const CONFIGS = [
        '.phpstan.neon',
        'phpstan.neon',
        '.phpstan.neon.dist',
        'phpstan.neon.dist',
        '.phpstan.dist.neon',
        'phpstan.dist.neon',
    ];

    public const PRESET = 'vendor/rlorenzo/mago-wordpress/wordpress-analyzer.mago.toml';

    /**
     * PHPStan identifiers and the Mago codes that report the same issues, from the lines both tools
     * flag on the bake-off codebases (bench/analyzer-parity.php). An identifier not listed has no
     * clear equivalent.
     */
    public const IDENTIFIERS = [
        'argument.type' => ['invalid-argument', 'null-argument', 'false-argument', 'possibly-invalid-argument'],
        'arguments.count' => [
            'too-many-arguments',
            'too-few-arguments',
            'rlorenzo/mago-wordpress/hook-callback-parameter-count',
        ],
        'assign.propertyType' => ['invalid-property-assignment-value', 'property-type-coercion'],
        'binaryOp.invalid' => ['invalid-operand'],
        'class.notFound' => ['non-existent-class-like'],
        'classConstant.notFound' => ['non-existent-class-constant'],
        'constant.notFound' => ['non-existent-constant'],
        'deadCode.unreachable' => ['unevaluated-code', 'useless-control-flow'],
        'foreach.nonIterable' => ['invalid-iterator', 'non-iterable-object-iteration'],
        'function.notFound' => ['non-existent-function'],
        'if.alwaysFalse' => ['impossible-condition'],
        'if.alwaysTrue' => ['redundant-condition'],
        'interface.notFound' => ['non-existent-class-like'],
        'method.childParameterType' => ['incompatible-parameter-type'],
        'method.childReturnType' => ['incompatible-return-type'],
        'method.nonObject' => ['invalid-method-access'],
        'method.notFound' => ['non-existent-method', 'non-documented-method'],
        'method.unused' => ['unused-method'],
        'new.static' => ['unsafe-instantiation'],
        'nullCoalesce.expr' => ['redundant-null-coalesce'],
        'offsetAccess.nonOffsetAccessible' => ['invalid-array-access'],
        'outOfClass.self' => ['self-outside-class-scope'],
        'paramTag.count' => ['rlorenzo/mago-wordpress/hook-docs-param-count'],
        'parameter.defaultValue' => ['invalid-parameter-default-value'],
        'parameter.phpDocType' => ['docblock-type-mismatch'],
        'parameterByRef.type' => ['reference-constraint-violation'],
        // phpDoc.parseError is mostly docblocks Mago tolerates; only HookDocsRule's share maps.
        'phpDoc.parseError' => ['rlorenzo/mago-wordpress/hook-docs-param-syntax'],
        'phpstanWP.wpConstant.fetch' => ['rlorenzo/mago-wordpress/wp-constant-fetch'],
        'property.defaultValue' => ['invalid-property-default-value'],
        'property.nonObject' => ['invalid-property-access'],
        'property.notFound' => ['non-existent-property', 'non-documented-property'],
        'property.onlyWritten' => ['write-only-property'],
        'property.phpDocType' => ['docblock-type-mismatch'],
        'property.unused' => ['unused-property'],
        'return.empty' => ['invalid-return-statement'],
        'return.missing' => ['missing-return-statement', 'rlorenzo/mago-wordpress/filter-callback-missing-return'],
        'return.phpDocType' => ['docblock-type-mismatch'],
        'return.type' => ['invalid-return-statement', 'less-specific-return-statement'],
        'return.void' => ['invalid-return-statement', 'rlorenzo/mago-wordpress/action-callback-returns-value'],
        'staticMethod.notFound' => ['non-existent-method', 'non-documented-method'],
        'staticProperty.notFound' => ['non-existent-property'],
        'trait.notFound' => ['non-existent-class-like'],
        'variable.undefined' => ['undefined-variable', 'possibly-undefined-variable'],
    ];

    /** Parameters with no Mago setting, listed when set. */
    /** Kept whole even when they match the empty config's, as their meaning depends on the full value. */
    private const KEPT_PARAMETERS = [
        'checkExplicitMixed',
        'checkFunctionNameCase',
        'checkImplicitMixed',
        'checkInternalClassCaseSensitivity',
        'checkUninitializedProperties',
        'fileExtensions',
        'paths',
        'treatPhpDocTypesAsCertain',
    ];

    private const UNMAPPED_PARAMETERS = [
        'dynamicConstantNames',
        'earlyTerminatingFunctionCalls',
        'earlyTerminatingMethodCalls',
        'universalObjectCratesClasses',
    ];

    /** @var list<string> */
    private array $unmapped = [];

    /** Whether some ignoreErrors entries are left for `mago analyze --generate-baseline`. */
    private bool $baseline = false;

    /** @var list<string> the extensions Mago reads under `[source] paths` */
    private array $extensions = ['php'];

    private function __construct(
        private readonly string $dir,
    ) {}

    /** The PHPStan config in a directory, as the installed PHPStan would pick it, or null. */
    public static function find(string $dir): ?string
    {
        // PHPStan before 1.12.1 discovers only the names without a leading dot.
        $root = self::root("{$dir}/phpstan.neon");
        $version = $root === null ? null : self::version($root);
        $dotted = $version === null || version_compare($version, '1.12.1', '>=');
        foreach (self::CONFIGS as $name) {
            if (($dotted || $name[0] !== '.') && is_file("{$dir}/{$name}")) {
                return "{$dir}/{$name}";
            }
        }

        return null;
    }

    /** The phpstan/phpstan version Composer installed in a project, or null. */
    private static function version(string $root): ?string
    {
        $file = "{$root}/vendor/composer/installed.json";
        $installed = is_file($file) ? json_decode((string) file_get_contents($file), associative: true) : null;
        $packages = is_array($installed) ? $installed['packages'] ?? $installed : [];
        foreach (is_array($packages) ? $packages : [] as $package) {
            if (
                is_array($package)
                && ($package['name'] ?? null) === 'phpstan/phpstan'
                && is_string($package['version'] ?? null)
            ) {
                return ltrim($package['version'], characters: 'v');
            }
        }

        return null;
    }

    /** The nearest directory at or above the config's with `vendor/bin/phpstan`, or null. */
    public static function root(string $config): ?string
    {
        for ($dir = dirname($config);; $dir = dirname($dir)) {
            if (file_exists("{$dir}/vendor/bin/phpstan")) {
                return $dir;
            }

            if (dirname($dir) === $dir) {
                return null;
            }
        }
    }

    /**
     * The parameters the config sets, as `<project>/vendor/bin/phpstan dump-parameters` resolves them,
     * without PHPStan's and its installed extensions' defaults (a dump of an empty config); or why not.
     *
     * @return array<string, mixed>|string
     */
    public static function parameters(string $config, string $project): array|string
    {
        $phpstan = "{$project}/vendor/bin/phpstan";
        if (!file_exists($phpstan)) {
            return "{$phpstan} not found: install PHPStan to migrate {$config}";
        }

        $version = self::version($project);
        if ($version !== null && version_compare($version, '1.10.36', '<')) {
            return "PHPStan {$version} is installed; migrating {$config} needs 1.10.36 or later (dump-parameters --json)";
        }

        // An empty config needs some rule set; this one changes no parameter the migration reads. It
        // goes in a private, unpredictable directory, which mkdir() creates or fails on.
        $temp = sys_get_temp_dir() . '/mago-wordpress-' . bin2hex(random_bytes(8));
        if (!mkdir($temp, 0o700)) {
            return "Could not create the temporary directory {$temp}";
        }

        $empty = "{$temp}/empty.neon";
        try {
            $defaults = file_put_contents($empty, data: "parameters:\n\tcustomRulesetUsed: true\n") === false
                ? "Could not write {$empty}"
                : self::dump($phpstan, $empty, $project);
        } finally {
            if (is_file($empty)) {
                unlink($empty);
            }

            rmdir($temp);
        }

        $parameters = self::dump($phpstan, $config, $project);
        if (is_string($parameters)) {
            return $parameters;
        }

        if (is_string($defaults)) {
            return $defaults;
        }

        $set = [];
        foreach ($parameters as $name => $value) {
            $default = $defaults[$name] ?? null;
            if (is_array($value) && array_is_list($value) && is_array($default)) {
                /** @var list<mixed> $value */
                $value = array_values(array_filter(
                    $value,
                    static fn(mixed $item): bool => !in_array($item, $default, strict: true),
                ));
            }

            // A level-9 config that turns the mixed flags off has to say so, or level 9 brings them
            // back; `fileExtensions!: [inc]` drops php, which the remainder after subtraction hides.
            // An extension's `treatPhpDocTypesAsCertain: false` or `checkUninitializedProperties: true`
            // matches the defaults dump but still applies,
            // and the project's `paths` add to an extension's.
            if (in_array($name, self::KEPT_PARAMETERS, strict: true)) {
                $set[$name] = $parameters[$name];
            } elseif ($value !== $default && $value !== []) {
                $set[$name] = $value;
            }
        }

        return $set;
    }

    /** @return array<string, mixed>|string */
    private static function dump(string $phpstan, string $config, string $project): array|string
    {
        // stderr goes to an unnamed temporary file, not a second pipe: a pipe nobody reads while
        // stdout is drained would block PHPStan once it filled.
        $stderr = tmpfile();
        if ($stderr === false) {
            return 'Could not create a temporary file for PHPStan\'s errors';
        }

        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, $phpstan, 'dump-parameters', '--json', '-c', $config],
            [1 => ['pipe', 'w'], 2 => $stderr],
            $pipes,
            $project === '' ? null : $project,
        );
        if ($process === false || !isset($pipes[1])) {
            fclose($stderr);

            return "Could not run {$phpstan}";
        }

        $text = (string) stream_get_contents($pipes[1]);
        $status = proc_close($process);
        rewind($stderr);
        $errors = (string) stream_get_contents($stderr);
        fclose($stderr);
        $parameters = self::json($text);
        if ($status !== 0 || $parameters === null) {
            return "phpstan dump-parameters failed:\n" . trim($errors . "\n" . $text);
        }

        /** @var array<string, mixed> $parameters */
        return $parameters;
    }

    /**
     * The first complete JSON object in the dump. Anything printed before it (a deprecation notice, a
     * bootstrap's `Boot {dev}`) is skipped, braces included, and so is anything printed after it.
     *
     * @return array<string, mixed>|null
     */
    public static function json(string $text): ?array
    {
        for ($start = strpos($text, needle: '{'); $start !== false; $start = strpos($text, '{', $start + 1)) {
            $end = self::objectEnd($text, $start);
            $value = $end === null ? null : json_decode(substr($text, $start, $end - $start), associative: true);
            if (is_array($value)) {
                /** @var array<string, mixed> $value */
                return $value;
            }
        }

        return null;
    }

    /** The offset just past the `}` that closes the `{` at $start, skipping JSON strings, or null. */
    private static function objectEnd(string $text, int $start): ?int
    {
        $depth = 0;
        $string = false;
        for ($i = $start, $length = strlen($text); $i < $length; $i++) {
            $char = $text[$i];
            if ($string) {
                $i += $char === '\\' ? 1 : 0;
                $string = $char !== '"';
            } elseif ($char === '"') {
                $string = true;
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } elseif (($char === '}' || $char === ']') && --$depth === 0) {
                return $i + 1;
            }
        }

        return null;
    }

    /**
     * Adds the PHPStan settings to a `mago.toml` the phpcs migration generated (or to a bare one
     * extending wordpress.mago.toml, which runs the extension, when there is no ruleset).
     *
     * @param array<string, mixed> $parameters from `parameters()`
     * @return array{toml: string, unmapped: list<string>}
     */
    public static function migrate(array $parameters, string $dir, string $toml, string $configName): array
    {
        $migration = new self($dir);
        $level = $migration->level($parameters['level'] ?? null);
        $certain = ($parameters['treatPhpDocTypesAsCertain'] ?? true) !== false;
        // These report `mixed` misuse at any level; levels 9 and 10 turn them on unless the config
        // turns them off.
        $explicit = ($parameters['checkExplicitMixed'] ?? $level >= 9) === true;
        $implicit = ($parameters['checkImplicitMixed'] ?? $level >= 10) === true;
        $mixed = $explicit || $implicit;
        if ($explicit !== $implicit) {
            $migration->unmapped[] =
                "{$configName} "
                . ($explicit ? 'checkExplicitMixed' : 'checkImplicitMixed')
                . ' without '
                . ($explicit ? 'checkImplicitMixed' : 'checkExplicitMixed')
                . ': Mago checks explicit and implicit mixed together, so both are reported';
        }
        $groups = self::groups((string) file_get_contents(
            dirname(__DIR__, levels: 2) . '/wordpress-analyzer.mago.toml',
        ));
        $kept = array_filter(
            $groups,
            static fn(int|string $group): bool => match ($group) {
                'docblock' => !$certain,
                'other' => true,
                default => (int) $group === 9 ? !$mixed : $level < (int) $group,
            },
            ARRAY_FILTER_USE_KEY,
        );
        $extend = count($kept) === count($groups);

        $analyzer = '';
        if (($parameters['checkUninitializedProperties'] ?? false) === true) {
            $analyzer .= "check-property-initialization = true\n";
        }

        $functions = ($parameters['checkFunctionNameCase'] ?? false) === true;
        $classes = ($parameters['checkInternalClassCaseSensitivity'] ?? false) === true;
        if ($functions !== $classes) {
            $migration->unmapped[] =
                "{$configName} "
                . ($functions ? 'checkFunctionNameCase' : 'checkInternalClassCaseSensitivity')
                . ' without '
                . ($functions ? 'checkInternalClassCaseSensitivity' : 'checkFunctionNameCase')
                . ': Mago checks function and class name casing together, so both are reported';
        }
        if ($functions || $classes) {
            $analyzer .= "check-name-casing = true\n";
        }

        if ($level >= 6) {
            // Mago's check-missing-type-hints wants native types where PHPStan accepts a PHPDoc type.
            $migration->unmapped[] =
                "level {$level}: PHPStan level 6 reports a missing type (native or PHPDoc);"
                . ' Mago has no check that accepts a PHPDoc type (check-missing-type-hints wants native ones)';
        }

        // A plain list is analyseAndScan. analyse still scans for symbols, which analyzer excludes drop.
        $excludePaths = $parameters['excludePaths'] ?? [];
        $excludePaths = is_array($excludePaths) && array_is_list($excludePaths)
            ? ['analyseAndScan' => $excludePaths]
            : (is_array($excludePaths) ? $excludePaths : []);
        // Mago also matches the absolute path, where a leading `*`, `?` or `[` would cover files at the root too.
        $excludes = [];
        foreach ($migration->paths($excludePaths['analyseAndScan'] ?? []) as $exclude) {
            if (
                in_array($exclude[0] ?? '', ['*', '?', '['], strict: true)
                && !in_array($exclude, self::strings($excludePaths['analyseAndScan'] ?? []), strict: true)
            ) {
                $migration->unmapped[] =
                    "excludePaths {$dir}/{$exclude}: relative to the project, its leading wildcard would also match"
                    . ' files at the project root in Mago; list it by hand';
            } else {
                $excludes[] = $exclude;
            }
        }

        $analyseOnly = $migration->paths($excludePaths['analyse'] ?? []);
        if ($analyseOnly !== []) {
            $migration->unmapped[] =
                "{$configName} excludePaths.analyse ("
                . implode(', ', $analyseOnly)
                . '): Mago\'s analyzer'
                . ' excludes would drop their symbols too; [source] includes keeps the symbols without'
                . ' analyzing them, but also stops linting and formatting them';
        }

        if ($excludes !== []) {
            $converted = array_values(array_filter(array_map($migration->exclude(...), $excludes), is_string(...)));
            $analyzer .= $converted === [] ? '' : 'excludes = ' . self::list($converted) . "\n";
        }

        $ignores = $extend ? [] : array_merge(...array_values($kept));
        $entries = $parameters['ignoreErrors'] ?? [];
        $ignores = [...$ignores, ...$migration->ignoreErrors(is_array($entries) ? $entries : [])];
        if ($migration->baseline) {
            // A missing baseline file is fine until --generate-baseline writes it.
            $analyzer .= "baseline = \"analyzer-baseline.toml\"\n";
        }

        if ($ignores !== []) {
            $comment = $extend
                ? ''
                : "    # From wordpress-analyzer.mago.toml, without the groups for PHPStan level {$level}"
                . ($mixed && $level < 9 ? ', checkExplicitMixed/checkImplicitMixed' : '')
                . ($certain ? ' and docblock types taken as certain' : '')
                . ".\n";
            $analyzer .= "ignore = [\n{$comment}" . implode('', $ignores) . "]\n";
        }

        if (
            str_contains($toml, "\ncase-insensitive = true\n")
            && ($excludes !== [] || str_contains(implode('', $ignores), ' in = ['))
        ) {
            $migration->unmapped[] =
                "{$configName} excludePaths and ignoreErrors paths match case-sensitively, but the"
                . ' phpcs exclusions set [source.glob] case-insensitive = true, which applies to them too';
        }

        foreach (self::UNMAPPED_PARAMETERS as $name) {
            if (($parameters[$name] ?? []) !== []) {
                $migration->unmapped[] = "{$configName} {$name}: no Mago equivalent";
            }
        }

        $includes = $migration->paths([
            $parameters['scanFiles'] ?? [],
            $parameters['scanDirectories'] ?? [],
            $parameters['bootstrapFiles'] ?? [],
        ]);
        foreach ($includes as $include) {
            $exclude = $migration->excludedWithin($include, $excludes);
            if ($exclude !== null) {
                $migration->unmapped[] =
                    "{$configName} scans {$include}, but excludePaths {$exclude} excludes it from Mago's analyzer,"
                    . ' which drops its symbols too; narrow the exclusion by hand';
            }
        }

        $patches = $migration->paths($parameters['stubFiles'] ?? []);
        $paths = $migration->paths($parameters['paths'] ?? []);
        $extensions = array_values(array_filter(
            is_array($parameters['fileExtensions'] ?? null) ? $parameters['fileExtensions'] : [],
            is_string(...),
        ));
        if ($extensions === ['php']) {
            $extensions = [];
        } elseif ($extensions === [] && ($parameters['fileExtensions'] ?? null) === []) {
            $migration->unmapped[] = "{$configName} fileExtensions: []: Mago always reads some extension (php by default)";
        }

        if ($patches !== []) {
            $migration->unmapped[] =
                "{$configName} stubFiles became [source] patches: Mago patches only declarations it doesn't"
                . ' analyze (vendor, includes) and matches parameters by name, not position; check stubs'
                . ' that override project code or rename parameters';
        }

        $migration->extensions = $extensions === [] || self::existingPaths($toml) !== null ? ['php'] : $extensions;
        $original = $toml;
        $toml = $migration->source($toml, $paths, $includes, $patches, $configName);
        if ($extensions !== [] && self::existingPaths($original) !== null) {
            // [source] extensions applies to the linter and formatter too.
            $migration->unmapped[] =
                "{$configName} fileExtensions ("
                . implode(', ', $extensions)
                . '): [source] extensions would change which files the phpcs paths lint too; set it by hand';
        } elseif ($extensions !== []) {
            $toml = self::addToSource($toml, 'extensions = ' . self::list($extensions) . "\n");
        }
        $toml = self::header($toml, $extend, $parameters['phpVersion'] ?? null);
        if ($analyzer !== '') {
            $toml .= "\n[analyzer]\n# From {$configName}.\n{$analyzer}";
        }

        $migration->unmapped[] =
            "{$configName} rules, services and extensions (phpstan-wordpress's included) are not converted:"
            . ' this package ports phpstan-wordpress';

        return ['toml' => $toml, 'unmapped' => $migration->unmapped];
    }

    /**
     * The preset's ignore entries by group: '7', '8', '9' (PHPStan levels from which PHPStan reports
     * them), 'docblock' and 'other'. A group starts at a comment line after a blank line.
     *
     * @return array<array-key, list<string>> entry lines, comments included, each ending in "\n"
     */
    public static function groups(string $preset): array
    {
        $groups = [];
        $group = null;
        $previous = '';
        $inside = false;
        foreach (explode("\n", $preset) as $line) {
            $trimmed = trim($line);
            if ($trimmed === 'ignore = [') {
                $inside = true;
                $previous = '';
                continue;
            }

            if (!$inside || $trimmed === ']') {
                $inside = false;
                continue;
            }

            if ($previous === '' && str_starts_with($trimmed, '#')) {
                $group = match (true) {
                    str_contains($trimmed, 'levels 9-10') => '9',
                    str_contains($trimmed, 'level 8') => '8',
                    str_contains($trimmed, 'level 7') => '7',
                    str_contains($trimmed, 'treatPhpDocTypesAsCertain') => 'docblock',
                    default => 'other',
                };
            }

            $previous = $trimmed;
            if ($group !== null && $trimmed !== '') {
                $groups[$group][] = rtrim($line) . "\n";
            }
        }

        return $groups;
    }

    private function level(mixed $level): int
    {
        if ($level === 'max') {
            return 10;
        }

        $level = is_int($level) ? $level : (int) $level;
        if ($level < 5) {
            $this->unmapped[] =
                "level {$level}: the analyzer preset matches level 5; mago analyze reports more"
                . ' (ignore the codes you need with [analyzer] ignore)';
        }

        return $level;
    }

    /**
     * @param array<mixed> $entries
     * @return list<string> TOML entry lines
     */
    private function ignoreErrors(array $entries): array
    {
        $lines = [];
        $byMessage = 0;
        $counted = 0;
        $unknown = [];
        $shared = [];
        foreach ($entries as $entry) {
            $entry = is_array($entry) ? $entry : ['message' => $entry];
            $identifiers = self::strings([$entry['identifiers'] ?? [], $entry['identifier'] ?? []]);
            $message = $entry['message'] ?? $entry['messages'] ?? $entry['rawMessage'] ?? $entry['rawMessages'] ?? null;
            if ($identifiers === [] || $message !== null) {
                $byMessage++;
                continue;
            }

            // Mago's ignore has no limit, so a counted entry would hide every later report.
            if (isset($entry['count'])) {
                $counted++;
                continue;
            }

            // An empty `paths` matches no file.
            $scoped = isset($entry['paths']) || isset($entry['path']);
            // PHPStan matches paths with fnmatch, which has no `{a,b}`.
            $paths = array_map(self::glob(...), $this->paths([$entry['paths'] ?? [], $entry['path'] ?? []]));
            // Mago's `in` matches a prefix of the project-relative path, which neither the root (`.`) nor
            // a path outside the project is; its `/**/` matches no directory too, fnmatch's doesn't.
            $unscoped = array_values(array_filter(
                $paths,
                static fn(string $path): bool => (
                    $path === '.'
                    || str_starts_with($path, '/')
                    || str_starts_with($path, '../')
                    || str_contains($path, '/**/')
                    || str_starts_with($path, '**/')
                ),
            ));
            if ($unscoped !== []) {
                $this->unmapped[] =
                    'ignoreErrors '
                    . implode(', ', $identifiers)
                    . ' in '
                    . implode(', ', $unscoped)
                    . ': Mago\'s `in` matches paths inside the project, below its root, and its `/**/` also matches'
                    . ' no directory; list them by hand';
                $paths = array_values(array_diff($paths, $unscoped));
            }

            if ($scoped && $paths === []) {
                continue;
            }

            foreach ($identifiers as $identifier) {
                $codes = self::IDENTIFIERS[$identifier] ?? null;
                if ($codes === null) {
                    $unknown[$identifier] = ($unknown[$identifier] ?? 0) + 1;
                    continue;
                }

                $lines[] = "    # {$identifier}\n";
                $shared[$identifier] = self::sharing($identifier);
                foreach ($codes as $code) {
                    $lines[] = $paths === []
                        ? '    ' . self::string($code) . ",\n"
                        : sprintf(
                            "    { code = %s, in = %s },\n",
                            self::string($code),
                            self::list($paths, inline: true),
                        );
                }
            }
        }

        if ($byMessage > 0) {
            $this->unmapped[] =
                "ignoreErrors: {$byMessage} entries match a message (baselines included), which"
                . ' has no Mago equivalent; once the config is in place, run `mago analyze --generate-baseline`'
                . ' (the config sets [analyzer] baseline); it records every current issue, so review'
                . ' analyzer-baseline.toml, and list what it hides with `mago analyze --ignore-baseline`';
        }

        if ($counted > 0) {
            $this->unmapped[] =
                "ignoreErrors: {$counted} entries limit how many reports they ignore (count), which Mago's"
                . ' ignore cannot; once the config is in place, run `mago analyze --generate-baseline`'
                . ' (the config sets [analyzer] baseline); it records every current issue, so review'
                . ' analyzer-baseline.toml, and list what it hides with `mago analyze --ignore-baseline`';
        }

        $this->baseline = $byMessage > 0 || $counted > 0;

        foreach (array_filter($shared) as $identifier => $others) {
            $this->unmapped[] =
                "ignoreErrors identifier {$identifier}: its Mago codes also report "
                . implode(', ', $others)
                . ', which the converted ignore hides too';
        }

        arsort($unknown);
        foreach ($unknown as $identifier => $count) {
            $this->unmapped[] = "ignoreErrors identifier {$identifier} ({$count}): no Mago code known to match";
        }

        return array_values(array_unique($lines));
    }

    private function absolute(string $path): string
    {
        return str_starts_with($path, '/') ? $path : "{$this->dir}/{$path}";
    }

    /**
     * A PHPStan excludePaths entry as an `[analyzer] excludes` one. Mago reads an entry as a glob only
     * when it has a `*`, and PHPStan's fnmatch has no `{a,b}` alternatives, which Mago's glob does: the
     * braces outside `[...]` classes become literal. PHPStan reads `?` and `[` as fnmatch syntax too,
     * which Mago doesn't without a `*`, so such an entry is left out and listed. A `[` that opens no
     * class is literal to fnmatch, and a class of its own to Mago.
     */
    private function exclude(string $path): ?string
    {
        if (!str_contains($path, '*')) {
            if (preg_match('/[?\[]/', $path) === 1) {
                $this->unmapped[] = "excludePaths {$path}: a pattern without `*`, which Mago would read as a path";

                return null;
            }

            return $path;
        }

        // fnmatch's `/**/` needs a directory between, where Mago's matches none too; Mago's `*` crosses `/`.
        return str_replace('/**/', '/*/', self::glob($path));
    }

    /** An fnmatch pattern as a Mago glob: braces, and a `[` that opens no class, matched literally. */
    private static function glob(string $path): string
    {
        return (string) preg_replace_callback(
            '/\[!?\]?[^\]]*\]|[{}\[]/',
            static fn(array $match): string => strlen($match[0]) > 1 ? $match[0] : "[{$match[0]}]",
            $path,
        );
    }

    /**
     * The other PHPStan identifiers that one of $identifier's Mago codes also reports.
     *
     * @return list<string>
     */
    private static function sharing(string $identifier): array
    {
        $codes = self::IDENTIFIERS[$identifier] ?? [];
        $others = [];
        foreach (self::IDENTIFIERS as $name => $other) {
            if ($name !== $identifier && array_intersect($other, $codes) !== []) {
                $others[] = $name;
            }
        }

        return $others;
    }

    /**
     * Adds paths, includes and patches to `[source]`; phpcs's paths win, and a difference is listed.
     *
     * @param list<string> $paths
     * @param list<string> $includes
     * @param list<string> $patches
     */
    private function source(string $toml, array $paths, array $includes, array $patches, string $configName): string
    {
        $lines = '';
        // The ruleset's paths may be absolute; compare them in the form $paths and $includes have.
        $existing = self::existingPaths($toml);
        $existing = $existing === null
            ? null
            : array_map(fn(string $p): string => self::relative(self::normalize($p), $this->dir), $existing);
        if ($paths !== [] && $existing === null) {
            $lines .= 'paths = ' . self::list($paths) . "\n";
        }

        if ($paths !== [] && $existing !== null && $existing !== $paths) {
            $this->unmapped[] =
                "{$configName} paths ("
                . implode(', ', $paths)
                . ') differ from the phpcs ruleset\'s; mago analyze uses [source] paths';
        }

        $excludes = self::sourceExcludes($toml);
        foreach ($includes as $include) {
            $exclude = $this->excludedWithin($include, $excludes);
            if ($exclude !== null) {
                $this->unmapped[] =
                    "{$configName} scans {$include}, but the phpcs exclusion {$exclude} in [source] excludes"
                    . ' drops it from the analyzer too; move the exclusion to [linter] and [formatter] excludes';
            }
        }

        // Compared absolute, as Mago resolves them; written as spelled.
        $full = fn(string $path): string => self::normalize($this->absolute($path));
        $sources = array_map($full, $existing ?? $paths);
        // Mago ranks the longer configured string first, so an include above an analyzed path could win.
        $includes = array_values(array_filter($includes, function (string $include) use (
            $full,
            $sources,
            $configName,
        ): bool {
            foreach ($sources as $source) {
                if ($source !== $full($include) && self::under($source, [$full($include)])) {
                    $this->unmapped[] =
                        "{$configName} scans {$include}, which contains the analyzed path {$source}; Mago could"
                        . ' read that path for symbols only, so list the scanned files outside it by hand';

                    return false;
                }
            }

            return true;
        }));

        // A file under an analyzed path is scanned anyway; listing it in includes would stop its analysis.
        // Mago reads a file with another extension only when it is listed.
        $includes = array_values(array_filter(
            $includes,
            fn(string $include): bool => (
                !self::under($full($include), $sources)
                || !in_array($full($include), $sources, strict: true)
                && is_file($this->absolute($include))
                && !in_array(pathinfo($include, PATHINFO_EXTENSION), $this->extensions, strict: true)
            ),
        ));

        if ($includes !== []) {
            $lines .= '# Scanned for symbols, not analyzed (scanFiles, scanDirectories, bootstrapFiles).' . "\n";
            $lines .= 'includes = ' . self::list($includes) . "\n";
        }

        if ($patches !== []) {
            $lines .= "# stubFiles: their types override the declarations they redefine.\n";
            $lines .= 'patches = ' . self::list($patches) . "\n";
        }

        return self::addToSource($toml, $lines);
    }

    /**
     * The first of $excludes that covers $include or, for a directory, a file in it, or null.
     *
     * @param list<string> $excludes
     */
    private function excludedWithin(string $include, array $excludes): ?string
    {
        $exclude = $this->excludedBy($include, $excludes);
        $dir = $this->absolute($include);
        if ($exclude !== null || $excludes === [] || !is_dir($dir)) {
            return $exclude;
        }

        // ponytail: walks the whole directory; fine for scan directories, which are rarely huge.
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD, // skip unreadable subdirectories
        );
        foreach ($files as $file) {
            $exclude = $this->excludedBy(self::relative((string) $file, $this->dir), $excludes);
            if ($exclude !== null) {
                return $exclude;
            }
        }

        return null;
    }

    /**
     * The first of $excludes (paths or globs) that covers $include, or null.
     *
     * @param list<string> $excludes
     */
    private function excludedBy(string $include, array $excludes): ?string
    {
        foreach ($excludes as $exclude) {
            if (
                self::under($include, [$exclude])
                || fnmatch($exclude, $include, FNM_CASEFOLD)
                || fnmatch($exclude, $this->absolute($include), FNM_CASEFOLD)
            ) {
                return $exclude;
            }
        }

        return null;
    }

    /** Puts lines at the top of `[source]`, which it adds when there is none. */
    private static function addToSource(string $toml, string $lines): string
    {
        if ($lines === '') {
            return $toml;
        }

        if (!str_contains($toml, "\n[source]\n")) {
            return rtrim($toml, characters: "\n") . "\n\n[source]\n" . $lines;
        }

        return (string) preg_replace('/\n\[source\]\n/', "\n[source]\n" . self::escape($lines), $toml, limit: 1);
    }

    /**
     * The `[source] excludes` the phpcs migration wrote.
     *
     * @return list<string>
     */
    private static function sourceExcludes(string $toml): array
    {
        $start = strpos($toml, "\n[source]\n");
        if ($start === false) {
            return [];
        }

        $section = substr($toml, $start + 1);
        $end = strpos($section, "\n[");

        return self::existingPaths($end === false ? $section : substr($section, 0, $end), 'excludes') ?? [];
    }

    /**
     * The `[source] paths` the phpcs migration wrote, or null.
     *
     * @return list<string>|null
     */
    private static function existingPaths(string $toml, string $key = 'paths'): ?array
    {
        $string = '"(?:[^"\\\\]|\\\\.)*"';
        $match = [];
        if (preg_match("/^{$key} = \\[((?:\\s*{$string}\\s*,?)*)\\s*\\]/m", $toml, $match) !== 1) {
            return null;
        }

        $strings = [];
        preg_match_all("/{$string}/", $match[1], $strings);

        return array_map(static fn(string $value): string => (string) json_decode($value), $strings[0]);
    }

    /** @param list<string> $paths */
    private static function under(string $path, array $paths): bool
    {
        // relative() leaves a path outside the project absolute or `../`, which `.` doesn't cover.
        $outside = str_starts_with($path, '/') || str_starts_with($path, '../');
        foreach ($paths as $parent) {
            if (
                $parent === '.' && !$outside
                || $path === $parent
                || str_starts_with($path, rtrim($parent, characters: '/') . '/')
            ) {
                return true;
            }
        }

        return false;
    }

    /** Adds the analyzer preset to `extends` and sets `php-version`. */
    private static function header(string $toml, bool $extend, mixed $phpVersion): string
    {
        $version = is_array($phpVersion) ? $phpVersion['min'] ?? null : $phpVersion;
        $line = is_int($version)
            ? sprintf("\nphp-version = \"%d.%d", intdiv($version, num2: 10_000), intdiv($version % 10_000, num2: 100))
            . (($version % 100) === 0 ? '"' : sprintf('.%d"', $version % 100))
            : '';

        return (string) preg_replace_callback(
            '/^extends = ("[^"\n]*")$/m',
            static fn(array $m): string => (
                (
                    $extend
                        // Beside the lint preset the config already extends, wherever that resolves from.
                        ? "extends = [\n    {$m[1]},\n    "
                        . self::string(dirname(substr($m[1], 1, -1)) . '/' . basename(self::PRESET))
                        . ",\n]"
                        : $m[0]
                ) . $line
            ),
            $toml,
            limit: 1,
        );
    }

    /**
     * @param mixed $paths absolute, as PHPStan resolves them, in lists nested any depth
     * @return list<string> relative to the project where under it
     */
    private function paths(mixed $paths): array
    {
        return array_values(array_unique(array_map(fn(string $path): string => self::relative(
            $path,
            $this->dir,
        ), self::strings($paths))));
    }

    /** @return list<string> the strings in a value, in arrays nested any depth */
    private static function strings(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        $strings = [];
        foreach (is_array($value) ? $value : [] as $item) {
            $strings = [...$strings, ...self::strings($item)];
        }

        return $strings;
    }

    /** $path with `.` and `..` segments resolved, as Mago resolves a source path. */
    private static function normalize(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        $joined = implode('/', $parts);

        return str_starts_with($path, '/') ? "/{$joined}" : ($joined === '' ? '.' : $joined);
    }

    private static function relative(string $path, string $dir): string
    {
        $root = rtrim($dir, characters: '/');
        if (rtrim($path, characters: '/') === $root) {
            return '.';
        }

        return str_starts_with($path, "{$root}/") ? substr($path, strlen($root) + 1) : $path;
    }

    /** @param list<string> $values */
    private static function list(array $values, bool $inline = false): string
    {
        $items = array_map(self::string(...), $values);
        if ($inline || count($items) === 1) {
            return '[' . implode(', ', $items) . ']';
        }

        return "[\n    " . implode(",\n    ", $items) . ",\n]";
    }

    private static function string(string $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** A literal preg_replace replacement. */
    private static function escape(string $text): string
    {
        return (string) preg_replace('/[\\\\$]/', replacement: '\\\\$0', subject: $text);
    }
}
