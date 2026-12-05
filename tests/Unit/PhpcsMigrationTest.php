<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rlorenzo\MagoWordPress\Internal\PhpcsMigration;
use Rlorenzo\MagoWordPress\Settings;

use function file_get_contents;
use function file_put_contents;
use function implode;
use function json_encode;
use function mkdir;
use function rmdir;
use function str_replace;
use function symlink;
use function unlink;

/**
 * @mago-expect lint:too-many-methods
 * @mago-expect lint:cyclomatic-complexity
 */
final class PhpcsMigrationTest extends TestCase
{
    use TempProject;

    private const RULESET = <<<'XML'
        <?xml version="1.0"?>
        <ruleset name="Example">
          <file>.</file>
          <exclude-pattern>/vendor/*</exclude-pattern>
          <exclude-pattern type="relative">^build/*</exclude-pattern>
          <exclude-pattern>/themes/(?!twenty)*</exclude-pattern>
          <arg name="parallel" value="8"/>
          <config name="testVersion" value="7.4-"/>
          <config name="minimum_wp_version" value="6.2"/>
          <rule ref="WordPress-Extra"/>
          <rule ref="WordPress.WP.I18n">
            <properties><property name="text_domain" type="array"><element value="my-plugin"/></property></properties>
          </rule>
          <rule ref="WordPress.Security.EscapeOutput"><exclude-pattern>/templates/*</exclude-pattern></rule>
          <rule ref="WordPress.DB.PreparedSQL"><type>warning</type></rule>
          <rule ref="WordPress.Files.FileName.InvalidClassFileName"><type>warning</type></rule>
          <rule ref="WordPress.WP.AlternativeFunctions.json_encode_json_encode"><exclude-pattern>*</exclude-pattern></rule>
          <rule ref="WordPress.PHP.NoSilencedErrors">
            <properties><property name="customAllowedFunctionsList" type="array"><element value="ftp_connect"/></property></properties>
          </rule>
          <rule ref="Generic.PHP.DiscourageGoto"/>
          <rule ref="Generic.Files.LineLength"/>
          <rule ref="Generic.CodeAnalysis.JumbledIncrementer"><exclude-pattern>/legacy/*</exclude-pattern></rule>
          <rule ref="Generic.PHP.BacktickOperator"><severity>0</severity></rule>
          <rule ref="WooCommerce-Core"/>
        </ruleset>
        XML;

    /**
     * @return iterable<string, array{string, bool, null|string}>
     */
    public static function patterns(): iterable
    {
        yield 'unanchored directory' => ['/vendor/*', false, '*/vendor/*'];
        yield 'anchored relative' => ['^build/*', true, 'build/*'];
        yield 'escaped dot is literal, open end' => ['/src/deprecated\.php', false, '*/src/deprecated.php*'];
        yield 'bare dot is any character' => ['/blocks/*.asset.php', false, '*/blocks/*?asset?php*'];
        yield 'dollar closes the end' => ['/wp-config\.php$', false, '*/wp-config.php'];
        yield 'bare relative name' => ['tests/cli/', false, '*tests/cli/*'];
        yield 'lookahead' => ['/themes/(?!twenty)*', false, null];
        yield 'regex class' => ['/tests/\d+/*', false, null];
        yield 'anchored absolute' => ['^/home/*', false, null];
    }

    #[DataProvider('patterns')]
    public function testGlobTranslation(string $pattern, bool $relative, ?string $glob): void
    {
        self::assertSame($glob, PhpcsMigration::glob($pattern, $relative));
    }

    public function testMigratesARuleset(): void
    {
        $result = PhpcsMigration::migrate(self::RULESET, 'phpcs.xml');
        self::assertNotNull($result);

        $toml = $result['toml'];
        // Built on WordPress-Extra: the preset turns off what Extra leaves out (the three
        // WordPress-only sniffs, WordPress-Docs' missing-docs), so none of it is repeated here.
        self::assertStringContainsString('extends = "vendor/rlorenzo/mago-wordpress/wordpress-extra.mago.toml"', $toml);
        self::assertStringContainsString('paths = ["."]', $toml);
        self::assertStringContainsString('"*/vendor/*",', $toml);
        self::assertStringContainsString('"build/*",', $toml);
        // Mago's core rules get [linter.rules] entries; a partial override keeps the shipped enable.
        self::assertStringNotContainsString('prepared-sql', $toml);
        self::assertNull($result['extra']['exclude-patterns']['WordPress.Security.ValidatedSanitizedInput'] ?? null);
        self::assertNull($result['extra']['exclude-patterns']['WordPress.DB.SlowDBQuery'] ?? null);
        self::assertStringNotContainsString('missing-docs', $toml);
        self::assertArrayNotHasKey('standard', $result['extra']);

        self::assertSame(['my-plugin'], $result['extra']['text-domains'] ?? null);
        self::assertSame('6.2', $result['extra']['minimum-wp-version'] ?? null);
        // EscapeOutput is ported, so its exclude-pattern reaches the extension, not no-unescaped-output.
        self::assertSame(
            ['/templates/*'],
            $result['extra']['exclude-patterns']['WordPress.Security.EscapeOutput'] ?? null,
        );
        self::assertStringNotContainsString('no-unescaped-output', $toml);

        $unmapped = implode("\n", $result['unmapped']);
        self::assertStringContainsString('(?!twenty)', $unmapped);
        self::assertSame(
            ['*'],
            $result['extra']['exclude-patterns']['WordPress.WP.AlternativeFunctions.json_encode_json_encode'] ?? null,
        );
        self::assertStringContainsString('<type> on WordPress.Files.FileName.InvalidClassFileName', $unmapped);
        // A <type> on a whole sniff re-levels its extension rule through the `levels` setting.
        self::assertStringNotContainsString('<type> on WordPress.DB.PreparedSQL', $unmapped);
        self::assertSame(['wordpress/prepared-sql' => 'warning'], $result['extra']['levels'] ?? null);
        self::assertStringNotContainsString('customAllowedFunctionsList', $unmapped);
        self::assertSame(['ftp_connect'], $result['extra']['custom-allowed-functions-list'] ?? null);
        // Generic sniffs map to this package's generic/* rules and Mago core rules.
        self::assertStringNotContainsString('Generic.PHP.DiscourageGoto', $unmapped);
        self::assertStringContainsString('Generic.Files.LineLength', $unmapped);
        self::assertStringContainsString('no-shell-execute-string = { enabled = false }', $toml);
        self::assertSame(
            ['/legacy/*'],
            $result['extra']['exclude-patterns']['Generic.CodeAnalysis.JumbledIncrementer'] ?? null,
        );
        self::assertStringContainsString('WooCommerce-Core', $unmapped);
        self::assertStringContainsString('testVersion', $unmapped);
        self::assertStringContainsString('parallel', $unmapped);
        self::assertStringNotContainsString('text_domain', $unmapped);
    }

    public function testCoreRulesetExtendsTheCorePreset(): void
    {
        $result = PhpcsMigration::migrate(
            '<?xml version="1.0"?><ruleset name="x"><rule ref="WordPress-Core"/></ruleset>',
            'phpcs.xml',
        );
        self::assertNotNull($result);

        self::assertStringContainsString('wordpress-core.mago.toml', $result['toml']);
        self::assertStringNotContainsString('[linter.rules]', $result['toml']);
        self::assertSame([], $result['extra']);
    }

    public function testReIncludedSniffKeepsTheFullConfig(): void
    {
        $result = PhpcsMigration::migrate(
            '<?xml version="1.0"?><ruleset name="x"><rule ref="WordPress-Core"/>'
            . '<rule ref="WordPress.Security.EscapeOutput"/></ruleset>',
            'phpcs.xml',
        );
        self::assertNotNull($result);

        // The Core preset would turn EscapeOutput off, so the full config plus explicit exclusions.
        self::assertStringContainsString(
            'extends = "vendor/rlorenzo/mago-wordpress/wordpress.mago.toml"',
            $result['toml'],
        );
        self::assertStringContainsString('missing-docs = { enabled = false }', $result['toml']);
        self::assertSame(['*'], $result['extra']['exclude-patterns']['WordPress.PHP.IniSet'] ?? null);
        self::assertSame(['*'], $result['extra']['exclude-patterns']['WordPress.Security.NonceVerification'] ?? null);
        self::assertNull($result['extra']['exclude-patterns']['WordPress.Security.EscapeOutput'] ?? null);
    }

    public function testDocsStandardKeepsMissingDocs(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0"?>
            <ruleset name="x">
              <rule ref="WordPress-Extra"/>
              <rule ref="WordPress-Docs"/>
            </ruleset>
            XML;
        $result = PhpcsMigration::migrate($xml, 'phpcs.xml');
        self::assertNotNull($result);

        self::assertStringNotContainsString('missing-docs', $result['toml']);
    }

    /**
     * @return iterable<string, array{string, null|string}>
     */
    public static function sharedRuleRulesets(): iterable
    {
        $keyword = '<rule ref="WordPress-Extra"><exclude name="Generic.PHP.LowerCaseKeyword"/></rule>';
        yield 'keyword sniff excluded' => [$keyword, 'lowercase-keyword = { enabled = false }'];
    }

    #[DataProvider('sharedRuleRulesets')]
    public function testSharedCoreRuleOnlyChangesWhenItsSniffsAgree(string $rules, ?string $expected): void
    {
        $result = PhpcsMigration::migrate("<?xml version=\"1.0\"?><ruleset name=\"x\">{$rules}</ruleset>", 'phpcs.xml');
        self::assertNotNull($result);

        if ($expected === null) {
            // A disagreement is listed and the rule left alone, so nothing is silently turned off.
            self::assertStringNotContainsString('lowercase-keyword =', $result['toml']);
            self::assertStringContainsString("Mago's lowercase-keyword covers", implode("\n", $result['unmapped']));

            return;
        }

        self::assertStringContainsString($expected, $result['toml']);
    }

    public function testSniffPropertiesBecomeSettings(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0"?>
            <ruleset name="x">
              <rule ref="WordPress"/>
              <rule ref="WordPress.PHP.DevelopmentFunctions">
                <properties><property name="exclude" type="array"><element value="error_log"/></property></properties>
              </rule>
              <rule ref="WordPress.WP.DiscouragedFunctions">
                <properties><property name="exclude" type="array" value="query_posts, wp_reset_query"/></properties>
              </rule>
              <rule ref="WordPress.WP.AlternativeFunctions">
                <properties><property name="exclude" type="array"><element value="curl"/></property></properties>
              </rule>
              <rule ref="WordPress.DB.DirectDatabaseQuery">
                <properties><property name="customCacheGetFunctions" type="array"><element value="My_Cache_Get"/></property></properties>
              </rule>
              <rule ref="WordPress.Files.FileName">
                <properties>
                  <property name="strict_class_file_names" value="false"/>
                  <property name="is_theme" value="true"/>
                  <property name="custom_test_classes" type="array"><element value="\My\TestCase"/></property>
                </properties>
              </rule>
              <rule ref="WordPress.WP.GlobalVariablesOverride">
                <properties><property name="treat_files_as_scoped" value="true"/></properties>
              </rule>
            </ruleset>
            XML;

        $result = PhpcsMigration::migrate($xml, 'phpcs.xml');
        self::assertNotNull($result);
        self::assertSame(
            [
                'WordPress.PHP.DevelopmentFunctions' => ['error_log'],
                'WordPress.WP.DiscouragedFunctions' => ['query_posts', 'wp_reset_query'],
                'WordPress.WP.AlternativeFunctions' => ['curl'],
            ],
            $result['extra']['exclude-groups'] ?? null,
        );
        self::assertFalse($result['extra']['strict-class-file-names'] ?? null);
        self::assertTrue($result['extra']['is-theme'] ?? null);
        self::assertTrue($result['extra']['treat-files-as-scoped'] ?? null);
        self::assertSame(['\My\TestCase'], $result['extra']['custom-test-classes'] ?? null);

        $settings = Settings::fromArray($result['extra']);
        self::assertSame(['my\testcase'], $settings->customList('custom-test-classes'));
        self::assertSame(['my_cache_get'], $settings->customList('custom-cache-get-functions'));
        self::assertFalse($settings->strictClassFileNames);
    }

    public function testValueFormArrayPropertiesMigrateAndKeyedOnesAreListed(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0"?>
            <ruleset name="x">
              <rule ref="WordPress.WP.I18n">
                <properties><property name="text_domain" type="array" value="mydomain,other"/></properties>
              </rule>
              <rule ref="WordPress.Files.FileName">
                <properties><property name="custom_test_classes" type="array" value="k=>\My\Case"/></properties>
              </rule>
            </ruleset>
            XML;

        $result = PhpcsMigration::migrate($xml, 'phpcs.xml');
        self::assertNotNull($result);
        self::assertSame(['mydomain', 'other'], $result['extra']['text-domains'] ?? null);
        self::assertContains(
            'property custom_test_classes on WordPress.Files.FileName: key=>value entries are read as plain values, the keys are ignored',
            $result['unmapped'],
        );
    }

    public function testMetricsAndDocsSniffsBecomeCoreRuleSettings(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0"?>
            <ruleset name="x">
              <rule ref="WordPress-Extra"/>
              <rule ref="Generic.Metrics.CyclomaticComplexity">
                <properties><property name="complexity" value="8"/><property name="absoluteComplexity" value="12"/></properties>
                <exclude-pattern>*/class-*admin*.php</exclude-pattern>
              </rule>
              <rule ref="Generic.Metrics.NestingLevel">
                <properties><property name="nestingLevel" value="4"/><property name="absoluteNestingLevel" value="6"/></properties>
              </rule>
              <rule ref="Squiz.Commenting.FunctionComment.Missing">
                <exclude-pattern>*/templates/*</exclude-pattern>
              </rule>
            </ruleset>
            XML;
        $result = PhpcsMigration::migrate($xml, 'phpcs.xml');
        self::assertNotNull($result);

        $toml = $result['toml'];
        self::assertStringContainsString(
            'cyclomatic-complexity = { enabled = true, threshold = 8, method-threshold = 8, level = "warning", exclude = ["class-*admin*?php*", "*/class-*admin*?php*"] }',
            $toml,
        );
        self::assertStringContainsString('Mago counts && and ||', $toml);
        self::assertStringContainsString(
            'excessive-nesting = { enabled = true, threshold = 5, level = "warning" }',
            $toml,
        );
        self::assertStringContainsString('threshold = nestingLevel + 1', $toml);
        self::assertStringContainsString(
            'missing-docs = { enabled = true, functions = true, methods = true, classes = false, properties = false, constants = false, enum-cases = false, statics = false, level = "error", exclude = ["templates/*", "*/templates/*"] }',
            $toml,
        );
        self::assertStringNotContainsString('Generic.Metrics', (string) json_encode($result['extra']));
        self::assertSame(
            [
                'Squiz.Commenting.FunctionComment.Missing without Squiz.Commenting.FunctionComment.WrongStyle: missing-docs also reports a declaration whose comment is not a `/**` docblock (phpcs reports that as WrongStyle); turn the comment into a docblock or add @mago-expect lint:missing-docs',
                'property absoluteComplexity on Generic.Metrics.CyclomaticComplexity: no equivalent',
                'property absoluteNestingLevel on Generic.Metrics.NestingLevel: no equivalent',
            ],
            $result['unmapped'],
        );
        self::assertStringContainsString('which phpcs left to WrongStyle', $toml);
    }

    public function testExcludedMissingSniffReportsNoWrongStyleDifference(): void
    {
        $xml =
            '<?xml version="1.0"?><ruleset name="x"><rule ref="WordPress-Extra"/>'
            . '<rule ref="Squiz.Commenting.ClassComment.Missing"><exclude-pattern>*</exclude-pattern></rule>'
            . '<rule ref="Squiz.Commenting.VariableComment.Missing"/></ruleset>';
        $result = PhpcsMigration::migrate($xml, 'phpcs.xml');
        self::assertNotNull($result);

        $unmapped = implode("\n", $result['unmapped']);
        self::assertStringContainsString('VariableComment.WrongStyle', $unmapped);
        self::assertStringNotContainsString('ClassComment.WrongStyle', $unmapped);
    }

    public function testClassAndVariableCommentsTurnOnClassesAndProperties(): void
    {
        $xml =
            '<?xml version="1.0"?><ruleset name="x"><rule ref="WordPress-Extra"/>'
            . '<rule ref="Squiz.Commenting.ClassComment.Missing"/><rule ref="Squiz.Commenting.VariableComment.Missing"/></ruleset>';
        $result = PhpcsMigration::migrate($xml, 'phpcs.xml');
        self::assertNotNull($result);

        self::assertStringContainsString(
            'missing-docs = { enabled = true, functions = false, methods = false, classes = true, properties = true,',
            $result['toml'],
        );
        // Neither ruleset names WrongStyle, which phpcs reports for a non-docblock comment.
        self::assertCount(2, $result['unmapped']);
        self::assertStringContainsString('ClassComment.WrongStyle', $result['unmapped'][0]);

        $result = PhpcsMigration::migrate(
            str_replace(
                '</ruleset>',
                '<rule ref="Squiz.Commenting.ClassComment"/><rule ref="Squiz.Commenting.VariableComment.WrongStyle"/></ruleset>',
                $xml,
            ),
            'phpcs.xml',
        );
        self::assertNotNull($result);
        self::assertStringNotContainsString('missing-docs also reports', implode("\n", $result['unmapped']));
    }

    public function testMetricDefaultsAndExclusion(): void
    {
        $xml =
            '<?xml version="1.0"?><ruleset name="x"><rule ref="Generic.Metrics.CyclomaticComplexity"/>'
            . '<rule ref="Generic.Metrics.NestingLevel"><exclude-pattern>/legacy/*</exclude-pattern></rule>'
            . '<rule ref="Generic.Metrics.NestingLevel"><severity>0</severity></rule></ruleset>';
        $result = PhpcsMigration::migrate($xml, 'phpcs.xml');
        self::assertNotNull($result);

        self::assertStringContainsString(
            'cyclomatic-complexity = { enabled = true, threshold = 10, method-threshold = 10, level = "warning" }',
            $result['toml'],
        );
        self::assertStringContainsString('excessive-nesting = { enabled = false }', $result['toml']);
    }

    public function testNestedRulesetIsMergedAndFooterExplainsHooks(): void
    {
        $dir = $this->directory;
        file_put_contents(
            "{$dir}/phpcs.xml",
            '<?xml version="1.0"?><ruleset name="x"><rule ref="WordPress-Extra"/><rule ref="./names.xml"/></ruleset>',
        );
        file_put_contents(
            "{$dir}/names.xml",
            '<?xml version="1.0"?><ruleset name="n"><rule ref="WordPress.Files.FileName.NotHyphenatedLowercase"><exclude-pattern>*/a_b\\.php$</exclude-pattern></rule></ruleset>',
        );

        $output = PhpcsMigration::run([$dir], $dir);
        self::assertIsString($output);
        unlink("{$dir}/names.xml");

        self::assertStringContainsString('"*/a_b\\\\.php$"', $output);
        self::assertStringContainsString('Everything was migrated.', $output);
        self::assertStringContainsString('--minimum-fail-level warning', $output);
        self::assertStringContainsString('--reporting-format short', $output);
        self::assertStringContainsString('phpcs:ignore', $output);
        self::assertStringContainsString('mago-wordpress convert-comments', $output);
        self::assertStringContainsString('phpcs:ignoreFile', $output);
    }

    public function testWriteMergesComposerAndRefusesToOverwriteMagoToml(): void
    {
        $dir = $this->directory;
        file_put_contents("{$dir}/phpcs.xml.dist", self::RULESET);
        file_put_contents(
            "{$dir}/composer.json",
            data: "{\n\t\"name\": \"a/b\",\n\t\"require\": {},\n\t\"extra\": {\"mago-wordpress\": {\"honor-phpcs-comments\": false}}\n}\n",
        );

        self::assertIsString(PhpcsMigration::run([$dir], $dir));
        self::assertFileDoesNotExist("{$dir}/mago.toml");

        self::assertIsString(PhpcsMigration::run([$dir, '--write'], $dir));
        self::assertFileExists("{$dir}/mago.toml");
        $composer = (string) file_get_contents("{$dir}/composer.json");
        self::assertStringContainsString("\n\t\"require\": {},", $composer);
        self::assertStringContainsString('"honor-phpcs-comments": false', $composer);
        self::assertStringContainsString("\t\t\t\"text-domains\": [", $composer);

        self::assertSame(1, PhpcsMigration::run([$dir, '--write'], $dir));
        self::assertIsString(PhpcsMigration::run([$dir, '--write', '--force'], $dir));
    }

    public function testSymlinkedRulesetWritesBesideTheLink(): void
    {
        $dir = $this->directory;
        mkdir("{$dir}/shared");
        mkdir("{$dir}/plugin");
        // `.neon` inside the name doesn't make it a PHPStan config.
        file_put_contents("{$dir}/shared/phpcs.neon-backup.xml", self::RULESET);
        symlink("{$dir}/shared/phpcs.neon-backup.xml", "{$dir}/plugin/phpcs.xml");

        self::assertIsString(PhpcsMigration::run(['plugin/phpcs.xml', '--write'], $dir));
        self::assertFileExists("{$dir}/plugin/mago.toml");
        self::assertFileDoesNotExist("{$dir}/shared/mago.toml");
        self::assertIsString(PhpcsMigration::run(["{$dir}/shared/phpcs.neon-backup.xml"], $dir));
        foreach ([
            'plugin/composer.json',
            'plugin/mago.toml',
            'plugin/phpcs.xml',
            'shared/phpcs.neon-backup.xml',
        ] as $file) {
            unlink("{$dir}/{$file}");
        }
        rmdir("{$dir}/plugin");
        rmdir("{$dir}/shared");
    }
}
