<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;

use function ltrim;
use function sprintf;
use function str_contains;

/**
 * Reports WordPress constants that a function replaces, as phpstan-wordpress's WpConstantFetchRule
 * (`phpstanWP.wpConstant.fetch`) does, with its list and messages.
 *
 * A name imported with `use const` is checked under the name it imports; an unqualified name in a
 * namespace that declares its own constant of that name is not WordPress's.
 *
 * @internal
 */
final class WpConstantFetchRule implements NodeAnalysisHook
{
    public const CODE = 'wp-constant-fetch';

    private const REPLACEMENTS = [
        'BACKGROUND_COLOR' => "get_theme_support('custom-background')",
        'BACKGROUND_IMAGE' => "get_theme_support('custom-background')",
        'DISALLOW_FILE_MODS' => 'wp_is_file_mod_allowed()',
        'DOING_AJAX' => 'wp_doing_ajax()',
        'DOING_CRON' => 'wp_doing_cron()',
        'FORCE_SSL_ADMIN' => 'force_ssl_admin()',
        'FORCE_SSL_LOGIN' => 'force_ssl_admin()',
        'FS_METHOD' => 'get_filesystem_method()',
        'HEADER_IMAGE' => "get_theme_support('custom-header')",
        'HEADER_IMAGE_WIDTH' => "get_theme_support('custom-header')",
        'HEADER_IMAGE_HEIGHT' => "get_theme_support('custom-header')",
        'HEADER_TEXTCOLOR' => "get_theme_support('custom-header')",
        'MULTISITE' => 'is_multisite()',
        'NO_HEADER_TEXT' => "get_theme_support('custom-header')",
        'STYLESHEETPATH' => 'get_stylesheet_directory()',
        'SUBDOMAIN_INSTALL' => 'is_subdomain_install()',
        'TEMPLATEPATH' => 'get_template_directory()',
        'UPLOADS' => 'wp_get_upload_dir() or wp_upload_dir(null, false)',
        'VHOST' => 'is_subdomain_install()',
        'WP_ADMIN' => 'is_admin()',
        'WP_BLOG_ADMIN' => 'is_blog_admin()',
        'WP_CONTENT_URL' => 'content_url()',
        'WP_DEVELOPMENT_MODE' => 'wp_get_development_mode()',
        'WP_HOME' => 'home_url() or get_home_url()',
        'WP_INSTALLING' => 'wp_installing()',
        'WP_NETWORK_ADMIN' => 'is_network_admin()',
        'WP_PLUGIN_URL' => "plugins_url() or plugin_dir_url('')",
        'WP_POST_REVISIONS' => 'wp_revisions_to_keep()',
        'WP_SITEURL' => 'site_url() or get_site_url()',
        'WP_USER_ADMIN' => 'is_user_admin()',
        'WP_USE_THEMES' => 'wp_using_themes()',
        'WPMU_PLUGIN_URL' => 'plugins_url()',
    ];

    public function getTargets(): array
    {
        return [NodeKind::ConstantAccess];
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::SourceText];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $resolved = $context->source->getResolvedName($context->node);
        $written = $resolved !== null && $resolved->imported
            ? $resolved->name
            : $context->source->getText($context->node);
        $name = ltrim($written, '\\');
        $replacement = self::REPLACEMENTS[$name] ?? null;
        if ($replacement === null) {
            return;
        }

        if (
            $resolved !== null
            && !$resolved->imported
            && str_contains($resolved->name, '\\')
            && $context->codebase->constantExists($resolved->name)
        ) {
            return;
        }

        $context->report(
            Level::Error,
            self::CODE,
            Issue::new(
                sprintf('Found usage of constant %s. Use %s instead.', $name, $replacement),
                $context->node->span,
            ),
        );
    }
}
