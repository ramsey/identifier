<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the NIC
 * services, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Service\Nic;

use Ramsey\Test\Identifier\ReplacedFunctions;

function file_get_contents(string $filename): string | false
{
    /** @var string | false */
    return ReplacedFunctions::call('file_get_contents', $filename);
}

function function_exists(string $function): bool
{
    return ReplacedFunctions::exists($function);
}

/**
 * @return list<string> | false
 */
function glob(string $pattern, int $flags = 0): array | false
{
    /** @var list<string> | false */
    return ReplacedFunctions::call('glob', $pattern, $flags);
}

function is_readable(string $filename): bool
{
    /** @var bool */
    return ReplacedFunctions::call('is_readable', $filename);
}

/**
 * @return array<string, array<string, mixed>> | false
 */
function net_get_interfaces(): array | false
{
    /** @var array<string, array<string, mixed>> | false */
    return ReplacedFunctions::call('net_get_interfaces');
}

function random_int(int $min, int $max): int
{
    /** @var int */
    return ReplacedFunctions::call('random_int', $min, $max);
}

function shell_exec(string $command): string | false | null
{
    /** @var string | false | null */
    return ReplacedFunctions::call('shell_exec', $command);
}
