<?php

// The plugin loads php-stubs/wordpress-stubs, so WordPress functions and classes exist without an
// `includes` entry, and their conditional return types apply.
add_action('init', static function (): void {});

function myplugin_post_row(int $id): array
{
    return get_post($id, ARRAY_A) ?? [];
}

// wp_send_json() returns `never`, so this function needs no return after it.
function myplugin_ajax(): int
{
    if (rand(0, 1) === 1) {
        return 1;
    }
    wp_send_json([]);
}

// Constants WordPress defines at runtime come from the plugin's constants stub, typed by value.
function myplugin_cache_ttl(): int
{
    return HOUR_IN_SECONDS + KB_IN_BYTES + EP_ALL;
}

function myplugin_wrong_type(): string
{
    // @mago-expect analysis:invalid-return-statement
    return MINUTE_IN_SECONDS;
}

// Site-configured constants are not folded to a literal, so this is not an impossible condition.
function myplugin_debug(): string
{
    if (WP_DEBUG && SCRIPT_DEBUG) {
        return ABSPATH . WP_CONTENT_DIR;
    }

    return '';
}
