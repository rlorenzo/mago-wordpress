<?php

/**
 * Constants WordPress defines at runtime, which php-stubs/wordpress-stubs does not declare.
 *
 * Ported from szepeviktor/phpstan-wordpress `bootstrap.php` (MIT). Mago types a stub `define()` by its
 * value, so the constants a site configures (phpstan-wordpress `dynamicConstantNames`) get a non-literal
 * value of the right type: otherwise `if ( WP_DEBUG )` would read as always true. The analyzer plugin adds
 * this file as an in-memory stub; it is never executed.
 */

declare(strict_types=1);

// Configured per site (phpstan-wordpress dynamicConstantNames).
define('ABSPATH', (string) getenv('ABSPATH'));
define('WP_CONTENT_DIR', (string) getenv('WP_CONTENT_DIR'));
define('WP_PLUGIN_DIR', (string) getenv('WP_PLUGIN_DIR'));
define('WPMU_PLUGIN_DIR', (string) getenv('WPMU_PLUGIN_DIR'));
define('WP_LANG_DIR', (string) getenv('WP_LANG_DIR'));
define('WP_DEBUG', (bool) getenv('WP_DEBUG'));
// A log file path, or a bool.
define('WP_DEBUG_LOG', getenv('WP_DEBUG_LOG') === false ? (bool) getenv('WP_DEBUG') : (string) getenv('WP_DEBUG_LOG'));
// `null` leaves PHP's display_errors setting alone.
define('WP_DEBUG_DISPLAY', getenv('WP_DEBUG_DISPLAY') === false ? null : (bool) getenv('WP_DEBUG_DISPLAY'));
define('SCRIPT_DEBUG', (bool) getenv('SCRIPT_DEBUG'));
define('EMPTY_TRASH_DAYS', (int) getenv('EMPTY_TRASH_DAYS'));
define('COOKIE_DOMAIN', (string) getenv('COOKIE_DOMAIN'));
define('WP_DEFAULT_THEME', (string) getenv('WP_DEFAULT_THEME'));
define('FS_CONNECT_TIMEOUT', (int) getenv('FS_CONNECT_TIMEOUT'));
define('FS_TIMEOUT', (int) getenv('FS_TIMEOUT'));
define('FS_CHMOD_DIR', (int) getenv('FS_CHMOD_DIR'));
define('FS_CHMOD_FILE', (int) getenv('FS_CHMOD_FILE'));

// Human-readable intervals.
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS);
define('DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS);
define('WEEK_IN_SECONDS', 7 * DAY_IN_SECONDS);
define('MONTH_IN_SECONDS', 30 * DAY_IN_SECONDS);
define('YEAR_IN_SECONDS', 365 * DAY_IN_SECONDS);

// Human-readable data sizes in bytes.
define('KB_IN_BYTES', 1024);
define('MB_IN_BYTES', 1024 * KB_IN_BYTES);
define('GB_IN_BYTES', 1024 * MB_IN_BYTES);
define('TB_IN_BYTES', 1024 * GB_IN_BYTES);
define('PB_IN_BYTES', 1024 * TB_IN_BYTES);
define('EB_IN_BYTES', 1024 * PB_IN_BYTES);
define('ZB_IN_BYTES', 1024 * EB_IN_BYTES);
define('YB_IN_BYTES', 1024 * ZB_IN_BYTES);

// wpdb output types.
define('OBJECT', 'OBJECT');
define('OBJECT_K', 'OBJECT_K');
define('ARRAY_A', 'ARRAY_A');
define('ARRAY_N', 'ARRAY_N');

// Rewrite API endpoint masks.
define('EP_NONE', 0);
define('EP_PERMALINK', 1);
define('EP_ATTACHMENT', 2);
define('EP_DATE', 4);
define('EP_YEAR', 8);
define('EP_MONTH', 16);
define('EP_DAY', 32);
define('EP_ROOT', 64);
define('EP_COMMENTS', 128);
define('EP_SEARCH', 256);
define('EP_CATEGORIES', 512);
define('EP_TAGS', 1024);
define('EP_AUTHORS', 2048);
define('EP_PAGES', 4096);
define('EP_ALL_ARCHIVES', EP_DATE | EP_YEAR | EP_MONTH | EP_DAY | EP_CATEGORIES | EP_TAGS | EP_AUTHORS);
define('EP_ALL', EP_PERMALINK | EP_ATTACHMENT | EP_ROOT | EP_COMMENTS | EP_SEARCH | EP_PAGES | EP_ALL_ARCHIVES);
