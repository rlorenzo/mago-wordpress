<?php

declare(strict_types=1);

namespace HookDocsLocal;

use function do_action as fire;

function do_action(int $id, int $other): void
{
}

function run(int $id): void
{
    /**
     * A local do_action() with two parameters is not WordPress's.
     *
     * @param int $id    The ID.
     * @param int $other The other.
     */
    do_action($id, $id);

    /**
     * An aliased import is WordPress's do_action().
     *
     * @param int $id The ID.
     */
    // @mago-expect analysis:rlorenzo/mago-wordpress/hook-docs-param-count
    fire('hook_docs_alias', $id, $id);
}
