<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier;

use Closure;
use ErrorException;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use Ramsey\Identifier\Internal\MonotonicState;
use Ramsey\Identifier\Uuid\Internal\GregorianState;
use ReflectionClass;

use function restore_error_handler;
use function set_error_handler;

/**
 * A base test case for common test functionality
 */
abstract class TestCase extends PHPUnitTestCase
{
    use MockeryPHPUnitIntegration;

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
}
