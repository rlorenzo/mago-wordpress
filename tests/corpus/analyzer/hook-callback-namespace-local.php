<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Tests\HookCallbackNamespaceLocal;

/** A namespace-local function that shadows WordPress's, so it isn't checked. */
function add_action(string $hook, callable $callback): void
{
    $callback($hook);
}

add_action('init', static fn(): int => 1);

// Fully qualified, it is WordPress's.
// @mago-expect analysis:rlorenzo/mago-wordpress/action-callback-returns-value
\add_action('init', static fn(): int => 1);
