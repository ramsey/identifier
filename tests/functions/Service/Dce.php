<?php

/**
 * Functions that stand in for PHP's functions in the namespace of the DCE
 * services, so that a test can set what each returns
 */

declare(strict_types=1);

namespace Ramsey\Identifier\Service\Dce;

use Ramsey\Test\Identifier\ReplacedFunctions;

function function_exists(string $function): bool
{
    return ReplacedFunctions::exists($function);
}

function posix_getegid(): int
{
    /** @var int */
    return ReplacedFunctions::call('posix_getegid');
}

function posix_geteuid(): int
{
    /** @var int */
    return ReplacedFunctions::call('posix_geteuid');
}

function shell_exec(string $command): string | false | null
{
    /** @var string | false | null */
    return ReplacedFunctions::call('shell_exec', $command);
}
