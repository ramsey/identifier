<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the UUID
 * classes' internal classes, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Uuid\Internal;

use Ramsey\Test\Identifier\ReplacedFunctions;

function extension_loaded(string $extension): bool
{
    /** @var bool */
    return ReplacedFunctions::call('extension_loaded', $extension);
}

function function_exists(string $function): bool
{
    return ReplacedFunctions::exists($function);
}

function getmypid(): int | false
{
    /** @var int | false */
    return ReplacedFunctions::call('getmypid');
}

function ini_get(string $option): string | false
{
    /** @var string | false */
    return ReplacedFunctions::call('ini_get', $option);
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

/**
 * @return non-empty-string
 */
function uuid_from_bin(string $bytes): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_from_bin', $bytes);
}

/**
 * @return non-empty-string
 */
function uuid_to_bin(string $uuid): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_to_bin', $uuid);
}

/**
 * @return non-empty-string
 */
function uuid_v1(): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_v1');
}

/**
 * @return non-empty-string
 */
function uuid_v6(): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_v6');
}
