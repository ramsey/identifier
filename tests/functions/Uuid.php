<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the UUID
 * classes, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Uuid;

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

function function_exists(string $function): bool
{
    return ReplacedFunctions::exists($function);
}

function microtime(bool $asFloat = false): float
{
    /** @var float */
    return ReplacedFunctions::call('microtime', $asFloat);
}

function random_int(int $min, int $max): int
{
    /** @var int */
    return ReplacedFunctions::call('random_int', $min, $max);
}

/**
 * @return non-empty-string
 */
function uuid_v3(string $ns, string $name): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_v3', $ns, $name);
}

/**
 * @return non-empty-string
 */
function uuid_v4(): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_v4');
}

/**
 * @return non-empty-string
 */
function uuid_v5(string $ns, string $name): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_v5', $ns, $name);
}

/**
 * @return non-empty-string
 */
function uuid_v7(): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_v7');
}

/**
 * @return non-empty-string
 */
function uuid_v8(string $bytes): string
{
    /** @var non-empty-string */
    return ReplacedFunctions::call('uuid_v8', $bytes);
}
