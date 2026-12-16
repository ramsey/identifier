<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier;

use Closure;
use ErrorException;
use LogicException;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use Ramsey\Identifier\Internal\FastUuidExtension;
use Ramsey\Identifier\Internal\MonotonicState;
use Ramsey\Identifier\Uuid\Internal\GregorianState;
use ReflectionClass;

use function extension_loaded;
use function in_array;
use function restore_error_handler;
use function set_error_handler;

/**
 * A base test case for common test functionality
 */
abstract class TestCase extends PHPUnitTestCase
{
    use MockeryPHPUnitIntegration;

    /**
     * The extensions that may fork the process, which the tests make look as
     * if they are not loaded
     */
    private const array FORKING_EXTENSIONS = ['openswoole', 'swoole'];

    /**
     * Makes this library act as if the fast_uuid extension is not loaded, so
     * that each test runs the code of this library unless it asks for the
     * extension
     *
     * Swoole and OpenSwoole also look as if they are not loaded, so that
     * whether the process may fork does not depend on the PHP that runs the
     * tests.
     */
    #[Before]
    protected function withoutFastUuid(): void
    {
        $this->forgetFastUuidCheck();

        ReplacedFunctions::replace(
            'extension_loaded',
            static fn (string $extension): bool => $extension !== 'fast_uuid'
                && !in_array($extension, self::FORKING_EXTENSIONS, true)
                && extension_loaded($extension),
        );
    }

    /**
     * Clears what the test set for the PHP functions that the tests replace
     */
    #[After]
    protected function resetReplacedFunctions(): void
    {
        ReplacedFunctions::reset();
    }

    /**
     * Removes the state that the factories of a process share
     */
    #[After]
    protected function resetSharedState(): void
    {
        (new ReflectionClass(MonotonicState::class))->setStaticPropertyValue('shared', null);
        (new ReflectionClass(GregorianState::class))->setStaticPropertyValue('shared', null);

        $this->forgetFastUuidCheck();
    }

    /**
     * Configures and returns a mock object
     *
     * @param class-string<T> $class
     *
     * @return T & MockInterface
     *
     * @template T
     */
    public function mockery(string $class, mixed ...$arguments): MockInterface
    {
        /** @var T & MockInterface */
        return Mockery::mock($class, ...$arguments);
    }

    /**
     * Lets this library use the fast_uuid extension that PHP has loaded
     *
     * A test that calls this method needs the extension.
     */
    protected function useFastUuid(): void
    {
        $this->forgetFastUuidCheck();

        ReplacedFunctions::replace(
            'extension_loaded',
            static fn (string $extension): bool => !in_array($extension, self::FORKING_EXTENSIONS, true)
                && extension_loaded($extension),
        );
    }

    /**
     * Makes the functions that this library's own code calls for the time and
     * for random numbers throw, so that a test that calls useFastUuid() fails
     * unless the extension does the work
     */
    protected function onlyTheExtensionCreates(): void
    {
        $failure = new LogicException('This library made the UUID itself');

        ReplacedFunctions::throws('microtime', $failure);
        ReplacedFunctions::throws('random_int', $failure);
        ReplacedFunctions::throws('random_bytes', $failure);
    }

    /**
     * Makes the functions that this library's own code calls for the time and
     * for random bytes throw, and leaves random_int() alone, since this library
     * draws the clock sequence it keeps for a node that is not random
     */
    protected function noClockAndNoRandomBytes(): void
    {
        $failure = new LogicException('This library made the UUID itself');

        ReplacedFunctions::throws('microtime', $failure);
        ReplacedFunctions::throws('random_bytes', $failure);
    }

    /**
     * Makes this library act as if the fast_uuid extension is loaded and has
     * the version
     *
     * A test that calls this method replaces every function of the extension
     * that its code reaches.
     */
    protected function pretendFastUuid(string | false $version = '0.10.0'): void
    {
        $this->forgetFastUuidCheck();

        ReplacedFunctions::returns('extension_loaded', true);
        ReplacedFunctions::returns('phpversion', $version);
    }

    /**
     * Calls the function and returns its result, and throws an ErrorException
     * if PHP raises a warning, a notice, or a deprecation during the call
     *
     * @param Closure(): T $call
     *
     * @return T
     *
     * @template T
     */
    protected function callWithoutPhpErrors(Closure $call): mixed
    {
        set_error_handler(
            static fn (int $level, string $message): never => throw new ErrorException($message, 0, $level),
        );

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Makes this library ask again whether it can use the fast_uuid extension
     */
    private function forgetFastUuidCheck(): void
    {
        (new ReflectionClass(FastUuidExtension::class))->setStaticPropertyValue('usable', null);
    }
}
