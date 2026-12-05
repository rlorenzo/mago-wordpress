<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Tests;

use PHPUnit\Framework\TestCase;
use Rlorenzo\MagoWordPress\Internal\PhpstanMigration;

use function array_keys;
use function bin2hex;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

final class PhpstanMigrationTest extends TestCase
{
    private const BASE = "# Generated.\nextends = \"vendor/rlorenzo/mago-wordpress/wordpress.mago.toml\"\n";

    public function testPresetGroups(): void
    {
        $groups = PhpstanMigration::groups((string) file_get_contents(
            dirname(__DIR__, levels: 2) . '/wordpress-analyzer.mago.toml',
        ));

        self::assertSame(['9', '8', '7', 'other', 'docblock'], array_map('strval', array_keys($groups)));
        self::assertContains("    \"mixed-argument\",\n", $groups['9']);
        self::assertContains("    \"nullable-return-statement\",\n", $groups['8']);
        self::assertContains("    \"mixed-assignment\",\n", $groups['other']);
        self::assertContains("    \"docblock-type-contradiction\",\n", $groups['docblock']);
    }

    public function testLevelFiveWithUncertainDocblocksExtendsThePreset(): void
    {
        $result = PhpstanMigration::migrate(
            [
                'level' => 5,
                'treatPhpDocTypesAsCertain' => false,
                'phpVersion' => 80_200,
                'paths' => ['/p/src'],
                'excludePaths' => ['analyseAndScan' => ['/p/src/legacy/*'], 'analyse' => ['/p/src/generated']],
                'scanDirectories' => ['/p/stubs'],
                'scanFiles' => ['/p/src/functions.php'],
                'stubFiles' => ['/p/stubs/fix.stub'],
                'ignoreErrors' => [
                    ['identifier' => 'function.inner', 'path' => '/p/src/a.php'],
                    ['identifier' => 'variable.undefined', 'path' => '/p/src/b.php'],
                    ['identifier' => 'method.unused', 'count' => 2],
                    ['rawMessage' => 'x', 'identifier' => 'argument.type'],
                    ['identifier' => 'method.unused'],
                    ['message' => '#x#', 'identifier' => 'argument.type'],
                    '#Some message#',
                ],
            ],
            '/p',
            self::BASE,
            'phpstan.neon',
        );

        self::assertSame(<<<'TOML'
            # Generated.
            extends = [
                "vendor/rlorenzo/mago-wordpress/wordpress.mago.toml",
                "vendor/rlorenzo/mago-wordpress/wordpress-analyzer.mago.toml",
            ]
            php-version = "8.2"

            [source]
            paths = ["src"]
            # Scanned for symbols, not analyzed (scanFiles, scanDirectories, bootstrapFiles).
            includes = ["stubs"]
            # stubFiles: their types override the declarations they redefine.
            patches = ["stubs/fix.stub"]

            [analyzer]
            # From phpstan.neon.
            excludes = ["src/legacy/*"]
            baseline = "analyzer-baseline.toml"
            ignore = [
                # variable.undefined
                { code = "undefined-variable", in = ["src/b.php"] },
                { code = "possibly-undefined-variable", in = ["src/b.php"] },
                # method.unused
                "unused-method",
            ]

            TOML, $result['toml']);
        self::assertStringContainsString('ignoreErrors: 3 entries match a message', implode("\n", $result['unmapped']));
        self::assertStringContainsString('function.inner (1)', implode("\n", $result['unmapped']));
        self::assertStringContainsString('ignoreErrors: 1 entries limit', implode("\n", $result['unmapped']));
        self::assertStringContainsString('excludePaths.analyse (src/generated)', implode("\n", $result['unmapped']));
    }

    public function testHigherLevelWritesTheKeptGroups(): void
    {
        $toml = PhpstanMigration::migrate(
            ['level' => 'max', 'phpVersion' => ['min' => 80_212, 'max' => 80_499]],
            '/p',
            self::BASE,
            'phpstan.neon',
        )['toml'];

        self::assertStringContainsString('php-version = "8.2.12"', $toml);
        self::assertStringContainsString(
            'without the groups for PHPStan level 10 and docblock types taken as certain',
            $toml,
        );
        self::assertStringContainsString('"mixed-assignment"', $toml);
        self::assertStringNotContainsString('"mixed-argument"', $toml);
        self::assertStringNotContainsString('"docblock-type-contradiction"', $toml);
    }

    public function testPhpcsPathsWin(): void
    {
        $base = self::BASE . "\n[source]\npaths = [\n    \"src\",\n    \"a]b\",\n]\n";
        $result = PhpstanMigration::migrate(['level' => 5, 'paths' => ['/p/lib']], '/p', $base, 'phpstan.neon');

        self::assertStringContainsString("[source]\npaths = [\n    \"src\",\n", $result['toml']);
        self::assertStringContainsString('paths (lib) differ', implode("\n", $result['unmapped']));

        $same = PhpstanMigration::migrate(['level' => 5, 'paths' => ['/p/src', '/p/a]b']], '/p', $base, 'phpstan.neon');
        self::assertStringNotContainsString('differ', implode("\n", $same['unmapped']));

        // An absolute ruleset path covers a scan file under it.
        $absolute = PhpstanMigration::migrate(
            ['level' => 5, 'paths' => ['/p/src'], 'scanFiles' => ['/p/src/functions.php']],
            '/p',
            self::BASE . "\n[source]\npaths = [\"/p/src\"]\n",
            'phpstan.neon',
        );
        self::assertStringNotContainsString('differ', implode("\n", $absolute['unmapped']));
        self::assertStringNotContainsString('includes', $absolute['toml']);
        $dotted = PhpstanMigration::migrate(
            ['level' => 5, 'scanFiles' => ['/p/src/f.php']],
            '/p',
            self::BASE . "\n[source]\npaths = [\"sub/../src\"]\n",
            'phpstan.neon',
        );
        self::assertStringNotContainsString('includes', $dotted['toml']);
    }

    public function testStrictnessParameters(): void
    {
        $result = PhpstanMigration::migrate(
            [
                'level' => 5,
                'treatPhpDocTypesAsCertain' => false,
                'checkImplicitMixed' => true,
                'checkUninitializedProperties' => true,
                'checkFunctionNameCase' => true,
            ],
            '/p',
            self::BASE,
            'phpstan.neon',
        );
        $toml = $result['toml'];

        self::assertStringContainsString('checkImplicitMixed without checkExplicitMixed', implode(
            "\n",
            $result['unmapped'],
        ));
        self::assertStringContainsString('checkFunctionNameCase without checkInternalClassCaseSensitivity', implode(
            "\n",
            $result['unmapped'],
        ));
        self::assertStringContainsString("check-property-initialization = true\ncheck-name-casing = true\n", $toml);
        self::assertStringNotContainsString('wordpress-analyzer.mago.toml",', $toml);
        self::assertStringNotContainsString('"mixed-argument"', $toml);
        self::assertStringContainsString('"nullable-return-statement"', $toml);

        // An extension's checks show in the defaults dump too, and still apply.
        $dir = sys_get_temp_dir() . '/mago-wordpress-' . bin2hex(random_bytes(4));
        mkdir("{$dir}/vendor/bin", recursive: true);
        file_put_contents("{$dir}/vendor/bin/phpstan", <<<'PHP'
            <?php
            echo json_encode([
                'level' => str_ends_with($argv[4], 'empty.neon') ? null : 5,
                'checkUninitializedProperties' => true,
                'checkFunctionNameCase' => true,
                'checkInternalClassCaseSensitivity' => false,
            ]);
            PHP);
        try {
            $parameters = PhpstanMigration::parameters("{$dir}/phpstan.neon", $dir);
        } finally {
            unlink("{$dir}/vendor/bin/phpstan");
            rmdir("{$dir}/vendor/bin");
            rmdir("{$dir}/vendor");
            rmdir($dir);
        }

        self::assertIsArray($parameters);
        self::assertFalse($parameters['checkInternalClassCaseSensitivity']);
        $toml = PhpstanMigration::migrate($parameters, '/p', self::BASE, 'phpstan.neon')['toml'];
        self::assertStringContainsString("check-property-initialization = true\ncheck-name-casing = true\n", $toml);
    }

    public function testLevelNineWithMixedOffKeepsTheMixedGroup(): void
    {
        $toml = PhpstanMigration::migrate(
            ['level' => 9, 'checkExplicitMixed' => false, 'checkImplicitMixed' => false],
            '/p',
            self::BASE,
            'phpstan.neon',
        )['toml'];

        self::assertStringContainsString('"mixed-argument"', $toml);
        self::assertStringNotContainsString('"nullable-return-statement"', $toml);
    }

    public function testFileExtensionsStubsAndCaseInsensitiveGlobs(): void
    {
        $base = self::BASE . "\n[source.glob]\ncase-insensitive = true\n";
        $result = PhpstanMigration::migrate(
            ['level' => 5, 'fileExtensions' => ['php', 'inc'], 'excludePaths' => ['/p/src/legacy/*']],
            '/p',
            $base,
            'phpstan.neon',
        );

        self::assertStringContainsString("[source]\nextensions = [\n    \"php\",\n    \"inc\",\n]\n", $result['toml']);
        self::assertStringContainsString('case-insensitive = true', implode("\n", $result['unmapped']));

        $result = PhpstanMigration::migrate(
            ['level' => 5, 'fileExtensions' => [], 'stubFiles' => ['/p/stubs/a.stub']],
            '/p',
            self::BASE,
            'phpstan.neon',
        );
        $unmapped = implode("\n", $result['unmapped']);

        self::assertStringContainsString('patches = ["stubs/a.stub"]', $result['toml']);
        self::assertStringContainsString('fileExtensions: []', $unmapped);
        self::assertStringContainsString('stubFiles became [source] patches', $unmapped);
    }

    public function testReplacedExtensionsAndUnequalMixedFlagsAtLevelNine(): void
    {
        $result = PhpstanMigration::migrate(
            ['level' => 9, 'checkExplicitMixed' => false, 'checkImplicitMixed' => true, 'fileExtensions' => ['inc']],
            '/p',
            self::BASE,
            'phpstan.neon',
        );

        self::assertStringContainsString("extensions = [\"inc\"]\n", $result['toml']);
        self::assertStringContainsString('checkImplicitMixed without checkExplicitMixed', implode(
            "\n",
            $result['unmapped'],
        ));
    }

    public function testExternalScanFileStaysAnInclude(): void
    {
        $base = self::BASE . "\n[source]\npaths = [\".\"]\n";
        $result = PhpstanMigration::migrate(
            [
                'level' => 5,
                'scanFiles' => ['/other/shared.php', '/p/src/functions.php'],
                'fileExtensions' => ['php', 'inc'],
                'ignoreErrors' => [
                    ['identifier' => 'method.unused', 'paths' => ['/p', '/other/a.php']],
                    // Matches no file.
                    ['identifier' => 'variable.undefined', 'paths' => []],
                ],
            ],
            '/p',
            $base,
            'phpstan.neon',
        );
        $toml = $result['toml'];

        // The ruleset's paths keep their extensions, and `in` cannot name the project root.
        self::assertStringNotContainsString('extensions', $toml);
        self::assertStringNotContainsString('unused-method', $toml);
        self::assertStringNotContainsString('"undefined-variable"', $toml);
        self::assertContains(
            'ignoreErrors method.unused in ., /other/a.php: Mago\'s `in` matches paths inside the project, below its root,'
            . ' and its `/**/` also matches no directory; list them by hand',
            $result['unmapped'],
        );

        self::assertStringContainsString('includes = ["/other/shared.php"]', $toml);

        // The project root as a path covers every file in it.
        $toml = PhpstanMigration::migrate(
            ['level' => 5, 'paths' => ['/p'], 'scanFiles' => ['/p/src/functions.php']],
            '/p',
            self::BASE,
            'phpstan.neon',
        )['toml'];

        self::assertStringContainsString('paths = ["."]', $toml);
        self::assertStringNotContainsString('includes', $toml);

        // An analyzer exclusion drops a scan file's symbols too.
        $result = PhpstanMigration::migrate(
            [
                'level' => 5,
                'paths' => ['/p/src'],
                'excludePaths' => ['/p/src/legacy'],
                'scanFiles' => ['/p/src/legacy/shared.php'],
            ],
            '/p',
            self::BASE,
            'phpstan.neon',
        );
        self::assertContains(
            "phpstan.neon scans src/legacy/shared.php, but excludePaths src/legacy excludes it from Mago's analyzer,"
            . ' which drops its symbols too; narrow the exclusion by hand',
            $result['unmapped'],
        );

        // Under an analyzed path outside the project, it is analyzed instead.
        $toml = PhpstanMigration::migrate(
            ['level' => 5, 'paths' => ['/other'], 'scanFiles' => ['/other/shared.php']],
            '/p',
            self::BASE,
            'phpstan.neon',
        )['toml'];

        self::assertStringNotContainsString('includes', $toml);

        // An analyzed path above the project covers a scan file inside it.
        $toml = PhpstanMigration::migrate(
            ['level' => 5, 'paths' => ['/work'], 'scanFiles' => ['/work/site/src/f.php']],
            '/work/site',
            self::BASE,
            'phpstan.neon',
        )['toml'];
        self::assertStringNotContainsString('includes', $toml);

        // A scan directory containing an analyzed path is listed, not included.
        $result = PhpstanMigration::migrate(
            ['level' => 5, 'paths' => ['/work/site/src'], 'scanDirectories' => ['/work']],
            '/work/site',
            self::BASE,
            'phpstan.neon',
        );
        self::assertStringNotContainsString('includes', $result['toml']);
        self::assertStringContainsString('scans /work, which contains the analyzed path /work/site/src', implode(
            "\n",
            $result['unmapped'],
        ));
    }

    public function testDumpAndPathEdgeCases(): void
    {
        self::assertSame(['level' => 5], PhpstanMigration::json("Boot {dev}\n{\"level\": 5}\n"));
        self::assertNull(PhpstanMigration::json('Boot {dev}'));
        // Output after the dump is skipped, even another object.
        self::assertSame(['level' => 5], PhpstanMigration::json("{\"level\": 5}\nDone"));
        self::assertSame(
            ['level' => 5, 'paths' => ['a}"\\']],
            PhpstanMigration::json("{\"level\": 5, \"paths\": [\"a}\\\"\\\\\"]}\n{\"level\": 10}"),
        );

        $dir = sys_get_temp_dir() . '/mago-wordpress-' . bin2hex(random_bytes(4));
        mkdir("{$dir}/src", recursive: true);
        touch("{$dir}/src/a{b,c}.php");
        touch("{$dir}/src/generated.inc");
        touch("{$dir}/phpstan.neon.dist");
        touch("{$dir}/.phpstan.neon");
        mkdir("{$dir}/vendor/bin", recursive: true);
        mkdir("{$dir}/vendor/composer");
        touch("{$dir}/vendor/bin/phpstan");
        $installed = static fn(string $version) => file_put_contents(
            "{$dir}/vendor/composer/installed.json",
            "{\"packages\": [{\"name\": \"phpstan/phpstan\", \"version\": \"{$version}\"}]}",
        );
        // PHPStan 2 looks for the dotted name first; 1.11 doesn't; before 1.10.36 there's no dump.
        $installed('2.1.0');
        self::assertSame("{$dir}/.phpstan.neon", PhpstanMigration::find($dir));
        $installed('1.11.0');
        self::assertSame("{$dir}/phpstan.neon.dist", PhpstanMigration::find($dir));
        $installed('1.10.0');
        self::assertStringContainsString(
            'needs 1.10.36',
            (string) json_encode(PhpstanMigration::parameters("{$dir}/phpstan.neon.dist", $dir)),
        );
        unlink("{$dir}/vendor/bin/phpstan");
        unlink("{$dir}/vendor/composer/installed.json");
        rmdir("{$dir}/vendor/bin");
        rmdir("{$dir}/vendor/composer");
        rmdir("{$dir}/vendor");
        unlink("{$dir}/phpstan.neon.dist");
        unlink("{$dir}/.phpstan.neon");
        try {
            // Mago reads another extension only when listed; a phpcs exclusion drops a scan file.
            $scan = PhpstanMigration::migrate(
                ['level' => 5, 'scanFiles' => ["{$dir}/src/generated.inc", "{$dir}/legacy/shared.php"]],
                $dir,
                self::BASE . "\n[source]\npaths = [\"src\"]\nexcludes = [\"*/legacy/*\"]\n",
                'phpstan.neon',
            );
            mkdir("{$dir}/stubs/generated", recursive: true);
            touch("{$dir}/stubs/generated/helpers.php");
            $inside = PhpstanMigration::migrate(
                ['level' => 5, 'scanDirectories' => ["{$dir}/stubs"]],
                $dir,
                self::BASE . "\n[source]\npaths = [\"src\"]\nexcludes = [\"*/stubs/generated/*\"]\n",
                'phpstan.neon',
            );
            unlink("{$dir}/stubs/generated/helpers.php");
            rmdir("{$dir}/stubs/generated");
            rmdir("{$dir}/stubs");
            // A path that names the file selects it whatever its extension.
            $named = PhpstanMigration::migrate(
                ['level' => 5, 'paths' => ["{$dir}/src/generated.inc"], 'scanFiles' => ["{$dir}/src/generated.inc"]],
                $dir,
                self::BASE,
                'phpstan.neon',
            )['toml'];

            $result = PhpstanMigration::migrate(
                [
                    'level' => 5,
                    'treatPhpDocTypesAsCertain' => false,
                    'excludePaths' => [
                        'src/x{1,2}.php',
                        'src/*{[{}]}.php',
                        'src/?.php',
                        'src/*[]{}].php',
                        'src/**/old.php',
                        'src/*[.php',
                        "{$dir}/*/old.php",
                        "{$dir}/?*/new.php",
                        "{$dir}/[!x]*/odd.php",
                    ],
                    'ignoreErrors' => [
                        [
                            'identifier' => 'method.unused',
                            'paths' => ["{$dir}/src/a{b,c}.php", "{$dir}/src/*.php", "{$dir}/src/a[bc].php"],
                        ],
                        ['identifier' => 'variable.undefined', 'paths' => ["{$dir}/src/**/a.php", "{$dir}/**/a.php"]],
                        ['identifier' => 'return.empty'],
                    ],
                ],
                $dir,
                "extends = \"../vendor/rlorenzo/mago-wordpress/wordpress.mago.toml\"\n",
                'phpstan.neon',
            );
        } finally {
            unlink("{$dir}/src/a{b,c}.php");
            unlink("{$dir}/src/generated.inc");
            rmdir("{$dir}/src");
            rmdir($dir);
        }

        self::assertStringContainsString(
            "includes = [\n    \"src/generated.inc\",\n    \"legacy/shared.php\",\n]",
            $scan['toml'],
        );
        self::assertContains(
            'phpstan.neon scans legacy/shared.php, but the phpcs exclusion */legacy/* in [source] excludes drops it'
            . ' from the analyzer too; move the exclusion to [linter] and [formatter] excludes',
            $scan['unmapped'],
        );

        self::assertStringContainsString('the phpcs exclusion */stubs/generated/*', implode("\n", $inside['unmapped']));
        self::assertStringNotContainsString('includes', $named);
        $toml = $result['toml'];
        self::assertStringContainsString('in = ["src/a[{]b,c[}].php", "src/*.php", "src/a[bc].php"]', $toml);
        // fnmatch's `/**/` needs a directory between; a leading `*` must not reach above the project.
        self::assertStringNotContainsString('"undefined-variable"', $toml);
        self::assertStringContainsString('src/**/a.php, **/a.php: Mago', implode("\n", $result['unmapped']));
        self::assertStringNotContainsString('"*/old.php"', $toml);
        self::assertStringContainsString("excludePaths {$dir}/*/old.php", implode("\n", $result['unmapped']));
        self::assertStringContainsString("excludePaths {$dir}/?*/new.php", implode("\n", $result['unmapped']));
        self::assertStringNotContainsString('"?*/new.php"', $toml);
        self::assertStringContainsString("excludePaths {$dir}/[!x]*/odd.php", implode("\n", $result['unmapped']));
        // Without `*` Mago reads a path, braces and all; with it, braces outside a class become literal.
        self::assertStringContainsString('"src/x{1,2}.php",', $toml);
        self::assertStringContainsString('"src/*[{][{}][}].php",', $toml);
        self::assertStringContainsString('"src/*[]{}].php",', $toml);
        self::assertStringContainsString('"src/*/old.php",', $toml);
        self::assertStringContainsString('"src/*[[].php",', $toml);
        self::assertStringNotContainsString('src/?.php', $toml);
        self::assertContains(
            'excludePaths src/?.php: a pattern without `*`, which Mago would read as a path',
            $result['unmapped'],
        );
        self::assertContains(
            'ignoreErrors identifier return.empty: its Mago codes also report return.type, return.void, which the'
            . ' converted ignore hides too',
            $result['unmapped'],
        );
        self::assertStringContainsString('"../vendor/rlorenzo/mago-wordpress/wordpress-analyzer.mago.toml",', $toml);
    }
}
