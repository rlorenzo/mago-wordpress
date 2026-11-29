<?php

namespace Rules\UseKeywords;

use Foo\Bar;
use Foo\Bar as Baz;
use function Foo\bar;
use function Foo\bar as baz;
use const Foo\BAR;
use Foo\{A, B as C, function d, const E};

// @mago-expect lint:generic/use-statement-keyword-spacing
use Foo\Bar2  as Baz2;
// @mago-expect lint:generic/use-statement-keyword-spacing
use Foo\Bar3 as  Baz3;
// @mago-expect lint:generic/use-statement-keyword-spacing(2)
use Foo\Bar4   as   Baz4;
// @mago-expect lint:generic/use-statement-keyword-spacing
use function  Foo\bar2;
// @mago-expect lint:generic/use-statement-keyword-spacing
use const	Foo\BAR2;
// @mago-expect lint:generic/use-statement-keyword-spacing
use function
	Foo\bar3;
// @mago-expect lint:generic/use-statement-keyword-spacing
use Foo\{A2, function  d2};
// @mago-expect lint:generic/use-statement-keyword-spacing(2)
use Foo\{A3 as  B3, const  E3};

// Closures and traits are not imports.
$closure = function () use ( $value ) {};

class UsesTrait
{
	use SomeTrait  {
		foo  as  bar;
	}
}
// @mago-expect lint:generic/use-statement-keyword-spacing
use Foo\ {A4, function  d4};
