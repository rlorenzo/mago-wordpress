<?php

declare(strict_types=1);

/** IXR_Server::output() exits, so nothing has to be returned after it. */
function never_returns_respond(IXR_Server $server): string
{
    if (wp_doing_ajax()) {
        return 'ajax';
    }

    $server->output('<methodResponse/>');
}
