<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake\Internal;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Snowflake\Internal\SystemTime;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;

use const INF;
use const NAN;

class SystemTimeTest extends TestCase
{
    #[TestWith([0.0, 0])]
    #[TestWith([0.001, 1])]
    #[TestWith([0.000999, 0])]
    #[TestWith([0.0009996, 1])]
    #[TestWith([1.0, 1000])]
    #[TestWith([1700000000.123456, 1700000000123])]
    #[TestWith([1700000000.123, 1700000000123])]
    #[TestWith([1700000000.999999, 1700000000999])]
    #[TestWith([1700000000.9999996, 1700000001000])]
    #[TestWith([4102444800.001, 4102444800001])]
    #[TestWith([-0.000001, -1])]
    #[TestWith([-0.001, -1])]
    #[TestWith([-0.001001, -2])]
    #[TestWith([-1.0, -1000])]
    #[TestWith([-1.5, -1500])]
    #[TestWith([253402300799.5, 253402300799500])]
    #[TestWith([-62135596800.5, -62135596800500])]
    public function testMillisecondsCountsFromTheUnixEpoch(float $seconds, int $expected): void
    {
        ReplacedFunctions::returns('microtime', $seconds);

        $this->assertSame($expected, (new SystemTime())->milliseconds());
    }

    public function testMillisecondsAsksForTheTimeAsAFloat(): void
    {
        $arguments = [];
        ReplacedFunctions::replace('microtime', static function (bool $asFloat) use (&$arguments): float {
            $arguments[] = $asFloat;

            return 1.0;
        });

        (new SystemTime())->milliseconds();

        $this->assertSame([true], $arguments);
    }

    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    #[TestWith([9000000000000.0, '9000000000000.0'])]
    #[TestWith([-9000000000000.0, '-9000000000000.0'])]
    public function testMillisecondsThrowsForATimeThatIsNotACountOfSeconds(float $seconds, string $received): void
    {
        ReplacedFunctions::returns('microtime', $seconds);
        $systemTime = new SystemTime();

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The system must return the current time as a count of seconds; received ' . $received,
        );

        $systemTime->milliseconds();
    }

    public function testMillisecondsWithoutMicrotime(): void
    {
        ReplacedFunctions::remove('microtime');
        $systemTime = new SystemTime();

        $before = (int) ((float) (new DateTimeImmutable())->format('U.u') * 1000);
        $milliseconds = $systemTime->milliseconds();
        $after = (int) ((float) (new DateTimeImmutable())->format('U.u') * 1000) + 1;

        $this->assertGreaterThanOrEqual($before, $milliseconds);
        $this->assertLessThanOrEqual($after, $milliseconds);
    }

    public function testAsksOnceWhetherMicrotimeExists(): void
    {
        ReplacedFunctions::remove('microtime');
        $systemTime = new SystemTime();

        // The object was made when the function did not exist, so it does not
        // call it.
        ReplacedFunctions::replace('microtime', static fn (): never => throw new LogicException('Unexpected call'));

        $this->assertGreaterThan(1700000000000, $systemTime->milliseconds());
    }

    public function testUsesMicrotimeWhenItExists(): void
    {
        $systemTime = new SystemTime();
        ReplacedFunctions::returns('microtime', 5.0);

        $this->assertSame(5000, $systemTime->milliseconds());
    }
}
