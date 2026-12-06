<?php

// A pragma replaces a phpcs:ignore comment, which the sniff does not count as content after the brace.
function __pragma_after_brace( $a ) { // @mago-expect lint:wordpress/valid-function-name
	return $a;
}

// @mago-expect lint:generic/multi-line-function-declaration
function pragma_after_brace_plain( $a ) { // A plain comment is content.
	return $a;
}
