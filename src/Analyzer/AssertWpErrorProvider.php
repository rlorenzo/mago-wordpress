<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Mago\Sdk\Analyzer\Assertion\TypeAssertion;
use Mago\Sdk\Analyzer\Assertion\TypeAssertionKind;
use Mago\Sdk\Analyzer\AssertionProviderContext;
use Mago\Sdk\Analyzer\InvocationAssertions;
use Mago\Sdk\Analyzer\MethodAssertionProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\Type;

use function strtolower;

/**
 * Narrows `$this->assertWPError($actual)` to `WP_Error` and `assertNotWPError($actual)` to anything
 * else, as phpstan-wordpress's AssertWpErrorTypeSpecifyingExtension does. The methods are declared by
 * WordPress's test suite (`WP_UnitTestCase_Base`), which a project analyzes through `includes` (for
 * example wordpress-develop's tests/phpunit/includes, or wp-phpunit/wp-phpunit).
 *
 * @internal
 */
final class AssertWpErrorProvider implements MethodAssertionProvider
{
    private const CLASS_NAME = 'WP_UnitTestCase_Base';

    public function getTargets(): array
    {
        return [
            new MethodTarget(self::CLASS_NAME, 'assertWPError'),
            new MethodTarget(self::CLASS_NAME, 'assertNotWPError'),
        ];
    }

    public function getAssertions(AssertionProviderContext $context): ?InvocationAssertions
    {
        $kind = strtolower($context->invocation->name) === 'assertwperror'
            ? TypeAssertionKind::IsType
            : TypeAssertionKind::IsNotType;
        $error = Type::namedObject('WP_Error');

        return new InvocationAssertions(['$actual' => [new TypeAssertion($kind, $error)]]);
    }
}
