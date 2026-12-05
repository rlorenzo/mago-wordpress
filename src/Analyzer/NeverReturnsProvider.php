<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * `IXR_Server::output()` exits, which the stubs don't say; phpstan-wordpress lists it in
 * `earlyTerminatingMethodCalls`. The other calls it lists (`wp_send_json()`, `wp_nonce_ays()`,
 * `WP_Ajax_Response::send()`) are already `never` in the stubs.
 *
 * @internal
 */
final class NeverReturnsProvider implements MethodReturnTypeProvider
{
    public function getTargets(): array
    {
        return [new MethodTarget('IXR_Server', 'output')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        return Type::never();
    }
}
