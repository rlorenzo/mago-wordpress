<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Tests\HookCallbackEdgeCases;

use function add_filter as on_filter;

// An aliased import is checked under its real name.
// @mago-expect analysis:rlorenzo/mago-wordpress/filter-callback-missing-return
on_filter('filter', static function (): void {});

/** Mentions func_get_args only in a comment, so isn't variadic. */
function one_parameter(int $value): int
{
    // Not func_get_args().
    return $value;
}

// @mago-expect analysis:rlorenzo/mago-wordpress/hook-callback-parameter-count
on_filter('filter', __NAMESPACE__ . '\one_parameter', 10, 2);

function reads_all_arguments(int $value): int
{
    return $value + count(\func_get_args());
}

on_filter('filter', __NAMESPACE__ . '\reads_all_arguments', 10, 3);
