<?php

/**
 * Functions that stand in for PHP's functions in the namespace of this
 * package's internal classes, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Internal;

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
 * @param int<1, max> $length
 *
 * @return non-empty-string
 */
function random_bytes(int $length): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('random_bytes', $length);
}

function php_uname(string $mode = 'a'): string
{
    /** @var string */
    return ReplacedFunctions::call('php_uname', $mode);
}
