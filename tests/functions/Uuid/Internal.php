<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the UUID
 * classes' internal classes, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Uuid\Internal;

use Ramsey\Test\Identifier\ReplacedFunctions;

function function_exists(string $function): bool
{
    return ReplacedFunctions::exists($function);
}

function getmypid(): int | false
{
    /** @var int | false */
    return ReplacedFunctions::call('getmypid');
}

function microtime(bool $asFloat = false): float
{
    /** @var float */
    return ReplacedFunctions::call('microtime', $asFloat);
}

/**
 * @param int<0, 16383> $max
 *
 * @return int<0, 16383>
 */
function random_int(int $min, int $max): int
{
    /** @var int<0, 16383> */
    return ReplacedFunctions::call('random_int', $min, $max);
}
