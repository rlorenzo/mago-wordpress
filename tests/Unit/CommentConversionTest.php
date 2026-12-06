<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Tests;

use PHPUnit\Framework\TestCase;
use Rlorenzo\MagoWordPress\Internal\CommentConversion;

use function array_column;
use function array_filter;
use function dirname;
use function escapeshellarg;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function symlink;

/**
 * @mago-expect lint:too-many-methods
 */
final class CommentConversionTest extends TestCase
{
    use TempProject;

    public function testIgnoreBecomesACountedPragma(): void
    {
        $source = <<<'PHP'
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped upstream.
            echo $a,
                $b;
            echo $c; // phpcs:ignore WordPress.Security.EscapeOutput, WordPress.PHP.DontExtract
            PHP;

        $result = CommentConversion::convert($source, [
            [3, 'wordpress/escape-output'],
            [4, 'wordpress/escape-output'],
            [5, 'wordpress/escape-output'],
            [5, 'wordpress/dont-extract'],
            [5, 'cyclomatic-complexity'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            // @mago-expect lint:wordpress/escape-output(2) -- Escaped upstream.
            echo $a,
                $b;
            echo $c; // @mago-expect lint:wordpress/escape-output, lint:wordpress/dont-extract
            PHP, $result['source']);
        self::assertSame(['wordpress/escape-output' => 3, 'wordpress/dont-extract' => 1], $result['claimed']);
    }

    public function testWarningCodeConvertsToTheCompanionRule(): void
    {
        $source = <<<'PHP'
            <?php
            $page = absint($_GET['paged'] ?? 1); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            PHP;

        $result = CommentConversion::convert($source, [[2, 'wordpress/nonce-verification-warning']]);

        self::assertSame(<<<'PHP'
            <?php
            $page = absint($_GET['paged'] ?? 1); // @mago-expect lint:wordpress/nonce-verification-warning
            PHP, $result['source']);
    }

    public function testCommentThatCoversNothingKeepsOnlyItsReason(): void
    {
        $source = <<<'PHP'
            <?php
            // phpcs:ignore WordPress.WhiteSpace.OperatorSpacing -- exact match required
            $a = 1;
            // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            $b = 2;
            $c = 3; // phpcs:ignore WordPress.Security.EscapeOutput
            PHP;

        $result = CommentConversion::convert($source, [[5, 'wordpress/escape-output']]);

        self::assertSame("<?php\n// Exact match required.\n\$a = 1;\n\$b = 2;\n\$c = 3;", $result['source']);
        self::assertSame(['kept as plain comment', 'dropped', 'dropped'], array_column($result['notes'], 1));
    }

    public function testInlineHtmlGetsAThreeLinePhpBlock(): void
    {
        $source = "<?php ?>\n\t<?php // phpcs:ignore WordPress.WP.EnqueuedResources -- Dynamic URL ?>\n\t<script src=\"x.js\"></script>";

        $result = CommentConversion::convert($source, [[3, 'wordpress/enqueued-resources']]);

        self::assertSame(
            "<?php ?>\n\t<?php\n\t// @mago-expect lint:wordpress/enqueued-resources -- Dynamic URL\n\t?>\n\t<script src=\"x.js\"></script>",
            $result['source'],
        );
    }

    public function testRegionPlacesAPragmaBeforeEachStatement(): void
    {
        $source = <<<'PHP'
            <?php
            init();
            // phpcs:disable WordPress.DB.PreparedSQL -- Table names.
            $wpdb->query( "A $t" );

            $wpdb->query(
                "B $t"
            );
            // phpcs:enable WordPress.DB.PreparedSQL
            PHP;

        $result = CommentConversion::convert($source, [
            [4, 'wordpress/prepared-sql'],
            [7, 'wordpress/prepared-sql'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            init();
            // @mago-expect lint:wordpress/prepared-sql -- Table names.
            $wpdb->query( "A $t" );

            // @mago-expect lint:wordpress/prepared-sql -- Table names.
            $wpdb->query(
                "B $t"
            );
            PHP, $result['source']);
    }

    public function testRegionOverAFunctionMovesToItsDocblock(): void
    {
        $source = <<<'PHP'
            <?php
            /**
             * Reads the form.
             */
            function f() {
                // phpcs:disable WordPress.Security.NonceVerification.Missing
                $a = $_POST['a'];
                $b = $_POST['b'];
                // phpcs:enable WordPress.Security.NonceVerification.Missing
                return $a . $b;
            }
            PHP;

        $result = CommentConversion::convert($source, [
            [7, 'wordpress/nonce-verification'],
            [8, 'wordpress/nonce-verification'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            /**
             * Reads the form.
             * @mago-expect lint:wordpress/nonce-verification(2)
             */
            function f() {
                $a = $_POST['a'];
                $b = $_POST['b'];
                return $a . $b;
            }
            PHP, $result['source']);
    }

    public function testDisableWithoutEnableRunsToTheEndOfTheFile(): void
    {
        $source = <<<'PHP'
            <?php
            // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
            // phpcs:disable WordPress.Security.NonceVerification.Missing
            /**
             * Prints.
             */
            function f( $a ) {
                echo $a;
                echo $a;
            }
            echo sprintf(
                /* translators: %s: name */
                __( 'Hi %s', 'd' ),
                $_POST['a']
            );
            ?>
            <p><?php echo $b; ?></p>
            PHP;

        $result = CommentConversion::convert($source, [
            [8,  'wordpress/escape-output'],
            [9,  'wordpress/escape-output'],
            [13, 'wordpress/escape-output'],
            [14, 'wordpress/nonce-verification'],
            [17, 'wordpress/escape-output'],
        ]);

        // The pragma before the sprintf() keeps the translators comment next to its string.
        self::assertSame(<<<'PHP'
            <?php
            /**
             * Prints.
             * @mago-expect lint:wordpress/escape-output(2)
             */
            function f( $a ) {
                echo $a;
                echo $a;
            }
            // @mago-expect lint:wordpress/escape-output
            // @mago-expect lint:wordpress/nonce-verification
            echo sprintf(
                /* translators: %s: name */
                __( 'Hi %s', 'd' ),
                $_POST['a']
            );
            ?>
            <?php
            // @mago-expect lint:wordpress/escape-output
            ?>
            <p><?php echo $b; ?></p>
            PHP, $result['source']);
    }

    /**
     * Only what the phpcs comments really suppressed (the worker matches message codes) is
     * claimed, and a message code does not cover a Mago core rule.
     */
    public function testOnlySuppressedIssuesAreClaimed(): void
    {
        $source = <<<'PHP'
            <?php
            // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
            // phpcs:disable Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
            $a = $b = sanitize_text_field( $_POST['a'] );
            $c = $_POST['c'];
            PHP;

        $result = CommentConversion::convert(
            $source,
            [
                [4, 'wordpress/validated-sanitized-input'],
                [4, 'no-multi-assignments'],
                [5, 'wordpress/validated-sanitized-input'],
            ],
            [
                [4, 'no-multi-assignments'],
                [5, 'wordpress/validated-sanitized-input'],
            ],
        );

        self::assertSame(<<<'PHP'
            <?php
            // @mago-expect lint:wordpress/validated-sanitized-input
            $a = $b = sanitize_text_field( $_POST['a'] );
            $c = $_POST['c'];
            PHP, $result['source']);
        self::assertSame([], array_filter($result['extra']));
    }

    public function testSupersededCoreCodesAreRetargetedAndRecounted(): void
    {
        $source = <<<'PHP'
            <?php
            /**
             * @mago-expect lint:nonce-verification(3) -- Verified by the caller.
             */
            function f() {
                return $_POST['a'] . $_POST['b'];
            }
            // @mago-expect lint:no-unescaped-output, lint:no-debug-symbols -- CLI.
            echo $x; var_dump( $x );
            // @mago-ignore lint:prepared-sql -- Static.
            $wpdb->query( 'SELECT 1' );
            // @mago-expect lint:wordpress/escape-output, lint:no-unescaped-output
            echo $y, $z;
            PHP;

        $result = CommentConversion::convert($source, [
            [6,  'wordpress/nonce-verification'],
            [6,  'wordpress/nonce-verification'],
            [9,  'wordpress/escape-output'],
            [13, 'wordpress/escape-output'],
            [13, 'wordpress/escape-output'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            /**
             * @mago-expect lint:wordpress/nonce-verification(2) -- Verified by the caller.
             */
            function f() {
                return $_POST['a'] . $_POST['b'];
            }
            // @mago-expect lint:no-debug-symbols, lint:wordpress/escape-output -- CLI.
            echo $x; var_dump( $x );
            // Static.
            $wpdb->query( 'SELECT 1' );
            // @mago-expect lint:wordpress/escape-output(2)
            echo $y, $z;
            PHP, $result['source']);
    }

    public function testIgnoreFileIsListedNotConverted(): void
    {
        $result = CommentConversion::convert("<?php\n// phpcs:ignoreFile\necho \$a;", [[3, 'wordpress/escape-output']]);

        self::assertSame("<?php\n// phpcs:ignoreFile\necho \$a;", $result['source']);
        self::assertSame('not convertible', $result['notes'][0][1]);
    }

    /**
     * The whole command against a real worker: the lint run ignores phpcs comments, the
     * written pragmas leave nothing unfulfilled, and the pragma behaviours it relies on hold.
     */
    public function testCommandConvertsThroughARealLintRun(): void
    {
        $root = dirname(__DIR__, levels: 2);
        $this->lint('wordpress/escape-output', [], '');
        symlink("{$root}/vendor", "{$this->directory}/vendor");
        file_put_contents("{$this->directory}/fixture.php", <<<'PHP'
            <?php

            function f( $a ) {
            	// phpcs:ignore WordPress.Security.EscapeOutput -- Trusted.
            	echo $a, $a;
            	echo $a; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }

            PHP);

        $output = [];
        $status = 0;
        exec(
            'cd '
            . escapeshellarg($this->directory)
            . ' && php '
            . escapeshellarg("{$root}/bin/mago-wordpress")
            . ' convert-comments --write fixture.php 2>&1',
            $output,
            $status,
        );

        self::assertSame(0, $status, implode("\n", $output));
        self::assertStringContainsString('converted: 2', implode("\n", $output));
        self::assertStringContainsString(
            "// @mago-expect lint:wordpress/escape-output(2) -- Trusted.\n\techo \$a, \$a;\n"
            . "\techo \$a; // @mago-expect lint:wordpress/escape-output\n",
            (string) file_get_contents("{$this->directory}/fixture.php"),
        );
    }

    public function testCommandOnDotConvertsAFileWithNoIssues(): void
    {
        $root = dirname(__DIR__, levels: 2);
        // Without `[source] paths`, `mago list-files` lists nothing; the file must come from it, as it
        // has no issues for the lint run to report.
        $this->lint(
            'wordpress/escape-output',
            [],
            '',
            linterToml: "[source]\npaths = [\"fixture.php\"]\nexcludes = [\"vendor/**\"]\n",
        );
        symlink("{$root}/vendor", "{$this->directory}/vendor");
        file_put_contents("{$this->directory}/fixture.php", <<<'PHP'
            <?php

            declare(strict_types=1);

            // phpcs:ignore WordPress.Security.EscapeOutput
            $a = 1;

            PHP);

        $output = [];
        $status = 0;
        exec(
            'cd '
            . escapeshellarg($this->directory)
            . ' && php -d memory_limit=2G '
            . escapeshellarg("{$root}/bin/mago-wordpress")
            . ' convert-comments --write . 2>&1',
            $output,
            $status,
        );

        self::assertSame(0, $status, implode("\n", $output));
        self::assertSame(
            "<?php\n\ndeclare(strict_types=1);\n\n\$a = 1;\n",
            (string) file_get_contents("{$this->directory}/fixture.php"),
        );
    }

    /**
     * Mago rejects a whole report holding invalid UTF-8, and PHP names can be any bytes.
     */
    public function testNonUtf8NamesDoNotBreakTheReport(): void
    {
        [$status, $output] = $this->lint(
            'wordpress/valid-function-name,wordpress/valid-variable-name,wordpress/escape-output,wordpress/file-name',
            [],
            "function badName\xFF() {}\n\$badVar\xFE = 1;\necho \$a\xFD;\nclass Cl\xFC {}",
            flags: '--reporting-format json',
        );

        self::assertStringNotContainsString('not valid UTF-8', $output);
        self::assertStringContainsString('wordpress/valid-function-name', $output);
        self::assertStringContainsString('wordpress/valid-variable-name', $output);
        self::assertStringContainsString('wordpress/escape-output', $output);
        self::assertSame(1, $status);
    }

    /**
     * Pragma behaviours the command must avoid relying on (Mago 1.51.0).
     */
    public function testPragmaPitfalls(): void
    {
        [, $output] = $this->lint('wordpress/escape-output,wordpress/enqueued-resources', [], <<<'PHP'
            function f( $a ) {
                // @mago-ignore lint:wordpress/escape-output
                echo $a, $a;
                // @mago-expect lint:wordpress/escape-output
                $b = 1;
            }
            ?>
            <?php // @mago-expect lint:wordpress/enqueued-resources ?>
            <script src="http://example.com/x.js"></script>
            PHP, '--reporting-format emacs');

        self::assertStringContainsString('fixture.php:5:', $output, '@mago-ignore without a count silences one issue');
        self::assertStringContainsString('fixture.php:6:8:warning - unfulfilled-expect', $output);
        self::assertStringContainsString('fixture.php:10:', $output, 'a one-line block pragma misses inline HTML');
    }

    public function testPhpstanIgnoreCommentsBecomeAnalysisPragmas(): void
    {
        $source = <<<'PHP'
            <?php
            $a = foo(); // @phpstan-ignore-line
            // @phpstan-ignore-next-line
            $b = bar($a);
            /** @phpstan-ignore argument.type (legacy caller) */
            baz($b);
            $c = 1; // @phpstan-ignore variable.undefined
            // @phpstan-ignore-next-line
            $d = 2;
            PHP;

        $result = CommentConversion::convert($source, [], null, [
            [2, 'non-existent-function'],
            [4, 'non-existent-function'],
            [4, 'mixed-argument'],
            [6, 'invalid-argument'],
            [6, 'non-existent-function'],
            [7, 'mixed-assignment'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            $a = foo(); // @mago-expect analysis:non-existent-function
            // @mago-expect analysis:non-existent-function, analysis:mixed-argument
            $b = bar($a);
            /** @mago-expect analysis:invalid-argument -- legacy caller */
            baz($b);
            $c = 1;
            $d = 2;
            PHP, $result['source']);
    }

    public function testPhpstanIgnoreReasonsDocblocksAfterCodeAndMultilineComments(): void
    {
        $source = <<<'PHP'
            <?php
            // @phpstan-ignore variable.undefined (legacy variable), argument.type (legacy argument)
            foo($x);
            $a = $missing; /** @phpstan-ignore variable.undefined */
            /** @phpstan-ignore argument.type
             * Legacy caller.
             */
            foo($a);
            PHP;

        $result = CommentConversion::convert($source, [], null, [
            [3, 'undefined-variable'],
            [3, 'invalid-argument'],
            [4, 'undefined-variable'],
            [8, 'invalid-argument'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            // @mago-expect analysis:undefined-variable, analysis:invalid-argument -- legacy variable; legacy argument
            foo($x);
            $a = $missing; /** @mago-expect analysis:undefined-variable */
            /** @phpstan-ignore argument.type
             * Legacy caller.
             */
            foo($a);
            PHP, $result['source']);
        self::assertContains([5, 'not convertible', '/** @phpstan-ignore argument.type'], $result['notes']);
    }

    public function testPhpstanIgnoreLegacyReasonsNestedReasonsAndDocblocksBeforeCode(): void
    {
        $source = <<<'PHP'
            <?php
            $a = foo(); // @phpstan-ignore-line argument.type
            // @phpstan-ignore variable.undefined (legacy (compatibility))
            bar($x);
            /** @phpstan-ignore variable.undefined */ $b = $missing;
            /** @phpstan-ignore argument.type
             */
            foo(1); // @phpstan-ignore argument.type
            PHP;

        $result = CommentConversion::convert($source, [], null, [
            [2, 'non-existent-function'],
            [4, 'undefined-variable'],
            [4, 'non-existent-function'],
            [5, 'undefined-variable'],
            [8, 'invalid-argument'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            $a = foo(); // @mago-expect analysis:non-existent-function -- argument.type
            // @mago-expect analysis:undefined-variable -- legacy (compatibility)
            bar($x);
            /** @mago-expect analysis:undefined-variable */ $b = $missing;
            /** @phpstan-ignore argument.type
             */
            foo(1); // @mago-expect analysis:invalid-argument
            PHP, $result['source']);
    }

    public function testMessageCodesColonFormAndDroppedDocblockLines(): void
    {
        $source = <<<'PHP'
            <?php
            if ( 0 == $a ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
            	_e( 'Hi' ); // phpcs:ignore: WordPress.Security.EscapeOutput.UnsafePrintingFunction
            }
            /**
             * Summary.
             *
             * @phpcs:disable PHPCompatibility.FunctionNameRestrictions.NewMagicMethods.__unserializeFound
             *
             * @param array $data Data.
             */
            function f( $data ) {}
            /**
             * Summary.
             *
             * phpcs:ignore Generic.Files.LineLength.TooLong
             */
            function g() {}
            PHP;

        $result = CommentConversion::convert($source, [
            [2, 'generic/strict-comparisons'],
            [3, 'wordpress/escape-output'],
        ]);

        self::assertSame(<<<'PHP'
            <?php
            if ( 0 == $a ) { // @mago-expect lint:generic/strict-comparisons
            	_e( 'Hi' ); // @mago-expect lint:wordpress/escape-output
            }
            /**
             * Summary.
             *
             * @param array $data Data.
             */
            function f( $data ) {}
            /**
             * Summary.
             */
            function g() {}
            PHP, $result['source']);
    }
}
