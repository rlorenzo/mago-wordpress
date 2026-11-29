<?php

declare(strict_types=1);

// A separate file: the alias takes the name an import of the discouraged function uses elsewhere.
// alias_named_like_a_discouraged_function_is_not_flagged
use function someOtherFunction as wp_reset_query;
