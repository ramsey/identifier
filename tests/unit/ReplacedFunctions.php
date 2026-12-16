<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier;

use Closure;
use Error;
use Throwable;

use function array_shift;
use function array_values;
use function function_exists;
use function sprintf;

/**
 * Holds what a test has set for the PHP functions that this package calls
 * through a function of the same name in its own namespace
 *
 * The files in tests/functions define those functions, one file for each
 * namespace. Each passes its arguments to PHP's function unless a test has
 * set something for it here. {@see TestCase} clears everything after each
 * test.
 */
final class ReplacedFunctions
{
    /**
     * The PHP functions that have a function of the same name in a namespace
     * of this package
     */
    public const array NAMES = [
        'extension_loaded',
        'fast_uuid_random_bytes',
        'file_get_contents',
        'function_exists',
        'getmypid',
        'glob',
        'ini_get',
        'is_readable',
        'microtime',
        'net_get_interfaces',
        'php_uname',
        'phpversion',
        'posix_getegid',
        'posix_geteuid',
        'random_bytes',
        'random_int',
        'shell_exec',
        'uuid_from_bin',
        'uuid_to_bin',
        'uuid_v1',
        'uuid_v3',
        'uuid_v4',
        'uuid_v5',
        'uuid_v6',
        'uuid_v7',
        'uuid_v8',
    ];

    /**
     * @var array<string, Closure>
     */
    private static array $handlers = [];

    /**
     * @var array<string, true>
     */
    private static array $missing = [];

    /**
     * Calls the function a test has set for the name, or PHP's function when
     * no test has set one
     */
    public static function call(string $function, mixed ...$arguments): mixed
    {
        if (isset(self::$missing[$function])) {
            throw new Error(sprintf('Call to undefined function %s()', $function));
        }

        if (isset(self::$handlers[$function])) {
            return (self::$handlers[$function])(...$arguments);
        }

        /** @var callable-string $function */
        return $function(...$arguments);
    }

    /**
     * Returns what function_exists() returns for the name: false when a test
     * has removed the function, true when a test has replaced it, and PHP's
     * own result otherwise
     */
    public static function exists(string $function): bool
    {
        if (isset(self::$missing[$function])) {
            return false;
        }

        return isset(self::$handlers[$function]) || function_exists($function);
    }

    /**
     * Makes the function look as it does on a system that does not have it
     */
    public static function remove(string $function): void
    {
        self::$missing[$function] = true;
    }

    /**
     * Calls the closure in place of the function
     */
    public static function replace(string $function, Closure $handler): void
    {
        unset(self::$missing[$function]);
        self::$handlers[$function] = $handler;
    }

    /**
     * Clears everything the tests have set
     */
    public static function reset(): void
    {
        self::$handlers = [];
        self::$missing = [];
    }

    /**
     * Makes the function return each value in turn, and the last value for
     * every call after that
     */
    public static function returns(string $function, mixed $value, mixed ...$later): void
    {
        $later = array_values($later);

        self::replace($function, static function () use (&$value, &$later): mixed {
            $current = $value;

            if ($later !== []) {
                $value = array_shift($later);
            }

            return $current;
        });
    }

    /**
     * Makes the function throw
     */
    public static function throws(string $function, Throwable $throwable): void
    {
        self::replace($function, static fn (): never => throw $throwable);
    }
}
