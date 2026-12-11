<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the
 * Snowflake classes, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Snowflake;

use Ramsey\Test\Identifier\ReplacedFunctions;

/**
 * @param int<1, max> $length
 *
 * @return non-empty-string
 */
function random_bytes(int $length): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('random_bytes', $length);
}
