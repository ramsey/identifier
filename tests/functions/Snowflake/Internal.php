<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the
 * Snowflake classes' internal classes, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Snowflake\Internal;

use Ramsey\Test\Identifier\ReplacedFunctions;

function function_exists(string $function): bool
{
    return ReplacedFunctions::exists($function);
}

function microtime(bool $asFloat = false): float
{
    /** @var float */
    return ReplacedFunctions::call('microtime', $asFloat);
}

/**
 * @param int<0, max> $max
 *
 * @return int<0, max>
 */
function random_int(int $min, int $max): int
{
    /** @var int<0, max> */
    return ReplacedFunctions::call('random_int', $min, $max);
}
