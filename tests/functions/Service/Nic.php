<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the NIC
 * services, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Service\Nic;

use Ramsey\Test\Identifier\ReplacedFunctions;

function function_exists(string $function): bool
{
    return ReplacedFunctions::exists($function);
}

function random_int(int $min, int $max): int
{
    /** @var int */
    return ReplacedFunctions::call('random_int', $min, $max);
}
