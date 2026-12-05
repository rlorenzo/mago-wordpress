<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Composer\InstalledVersions;
use Mago\Sdk\Analyzer\InitializationContext;
use Mago\Sdk\Analyzer\InitializationHook;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;

use function dirname;
use function file_get_contents;
use function is_file;
use function is_string;

/**
 * WordPress knowledge for `mago analyze`, the counterpart of szepeviktor/phpstan-wordpress.
 *
 * Adds php-stubs/wordpress-stubs and the constants WordPress defines at runtime as in-memory stubs, so
 * a project needs no `[source] includes` entry (one under an excluded `vendor/` would be dropped). A
 * stub added here wins over the same declaration found through `includes`.
 *
 * Also checks hook callbacks (HookCallbackRule), hook docblocks (HookDocsRule, without its type check)
 * and constants a function replaces (WpConstantFetchRule), and narrows `assertWPError()`
 * (AssertWpErrorProvider) and `IXR_Server::output()` as never returning (NeverReturnsProvider).
 * The return types of `esc_sql()`, `shortcode_atts()` and `wp_parse_args()` come from
 * ArrayReturnTypesProvider and WpParseArgsProvider.
 */
final class WordPressPlugin implements Plugin, InitializationHook
{
    private const STUBS_PACKAGE = 'php-stubs/wordpress-stubs';

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(
            identifier: 'rlorenzo/mago-wordpress',
            name: 'WordPress',
            description: 'WordPress stubs and runtime constants.',
            aliases: ['wordpress'],
        );
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->registerInitializationHook($this);
        $registry->registerNodeAnalysisHook(new HookCallbackRule());
        $registry->registerNodeAnalysisHook(new WpConstantFetchRule());
        $registry->registerNodeAnalysisHook(new HookDocsRule());
        $registry->registerMethodAssertionProvider(new AssertWpErrorProvider());
        $registry->registerMethodReturnTypeProvider(new NeverReturnsProvider());
        $registry->registerFunctionReturnTypeProvider(new ArrayReturnTypesProvider());
        $registry->registerFunctionReturnTypeProvider(new WpParseArgsProvider());
    }

    public function initialize(InitializationContext $context): void
    {
        $stubs = self::wordPressStubs();
        if ($stubs !== null) {
            $context->addStub('wordpress-stubs.php', $stubs);
        }

        $constants = file_get_contents(dirname(__DIR__, levels: 2) . '/resources/stubs/wordpress-constants.php');
        if (is_string($constants)) {
            $context->addStub('wordpress-constants.php', $constants);
        }
    }

    private static function wordPressStubs(): ?string
    {
        $path = InstalledVersions::isInstalled(self::STUBS_PACKAGE)
            ? InstalledVersions::getInstallPath(self::STUBS_PACKAGE)
            : null;
        if ($path === null) {
            return null;
        }

        $file = $path . '/wordpress-stubs.php';
        $bytes = is_file($file) ? file_get_contents($file) : false;

        return is_string($bytes) ? $bytes : null;
    }
}
