<?php

declare(strict_types=1);

namespace {
    // wp-config.php and WordPress define these; define() reads the name as a string, not a fetch.
    define('DOING_AJAX', (bool) getenv('AJAX'));
    define('WP_CONTENT_URL', 'https://example.org/wp-content');
    define('MULTISITE', (bool) getenv('MULTISITE'));
    define('WP_ADMIN', (bool) getenv('ADMIN'));

    // @mago-expect analysis:rlorenzo/mago-wordpress/wp-constant-fetch
    if (DOING_AJAX) {
        echo 'ajax';
    }

    // @mago-expect analysis:rlorenzo/mago-wordpress/wp-constant-fetch
    echo \WP_CONTENT_URL;

    // Only read through define()/defined() as a string: not a fetch.
    if (!defined('WP_HOME')) {
        define('WP_HOME', 'https://example.org');
    }

    // Not on the list.
    echo PHP_EOL;
}

namespace Rlorenzo\MagoWordPress\Tests\WpConstantFetch {
    use const MULTISITE as NETWORK;

    const DOING_CRON = 'cron';

    // The namespace's own constant.
    echo DOING_CRON;

    // Falls back to WordPress's.
    // @mago-expect analysis:rlorenzo/mago-wordpress/wp-constant-fetch
    echo WP_ADMIN ? 'admin' : 'front';

    // Imported under another name.
    // @mago-expect analysis:rlorenzo/mago-wordpress/wp-constant-fetch
    echo NETWORK ? 'network' : 'single';
}
