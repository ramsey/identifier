<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\MonotonicState;
use Ramsey\Identifier\Ulid\UlidFactory;
use Ramsey\Identifier\Uuid\UuidV7Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function array_fill;
use function array_shift;
use function bin2hex;
use function chr;
use function hexdec;
use function pack;
use function random_bytes;
use function str_repeat;
use function strlen;
use function substr;

use const INF;
use const NAN;

/**
 * Tests the trait through the ULID factory, whose ULIDs hold the timestamp, the
 * fraction, and the counter with only zero bits between them, and through the
 * version 7 UUID factory where a test is about both
 */
class GeneratesMonotonicSequenceTest extends TestCase
{
    /**
     * 2023-11-14 22:13:20 UTC, as 48 bits of milliseconds in hexadecimal
     */
    private const string TIMESTAMP = '018bcfe56800';

    /**
     * The lengths of the random bytes the factories asked for, in order
     *
     * @var list<int>
     */
    private array $requests = [];

    private int $getmypidCalls = 0;

    protected function setUp(): void
    {
        $this->requests = [];
        $this->getmypidCalls = 0;
        $this->processIds(100);
        $this->randomBytes();
    }

    public function testBytesForTheSystemTime(): void
    {
        $this->times(1700000000.123456);

        $this->assertSame('018bcfe5687b' . '074b' . '0000000000000000', $this->create());
    }

    public function testBytesForTheSystemTimeWithoutMicrotime(): void
    {
        ReplacedFunctions::remove('microtime');

        $before = (int) ((float) (new DateTimeImmutable())->format('U.u') * 1000);
        $bytes = $this->create();
        $after = (int) ((float) (new DateTimeImmutable())->format('U.u') * 1000);

        $millisecond = (int) hexdec(substr($bytes, 0, 12));

        $this->assertGreaterThanOrEqual($before, $millisecond);
        $this->assertLessThanOrEqual($after, $millisecond);
    }

    public function testFactoryAsksOnceWhetherTheFunctionsExist(): void
    {
        ReplacedFunctions::remove('microtime');
        ReplacedFunctions::remove('getmypid');

        $factory = new UlidFactory();

        // The factory was made when the functions did not exist, so it does
        // not call them.
        ReplacedFunctions::replace('microtime', static fn (): never => throw new LogicException('Unexpected call'));
        ReplacedFunctions::replace('getmypid', static fn (): never => throw new LogicException('Unexpected call'));

        $this->assertSame('0000000000000000', substr(bin2hex($factory->create()->toBytes()), 16));
    }

    public function testBytesForADateTime(): void
    {
        $this->assertSame(
            '018bcfe5687b' . '074b' . '0000000000000000',
            $this->createFor('@1700000000.123456'),
        );
    }

    public function testBytesForADateTimeInAnotherTimeZone(): void
    {
        $this->assertSame(
            '018bcfe5687b' . '074b' . '0000000000000000',
            $this->createFor('2023-11-15 03:43:20.123456 +05:30'),
        );
    }

    #[TestWith(['000000', 0.0, '0000'])]
    #[TestWith(['000001', 0.000001, '0004'])]
    #[TestWith(['000456', 0.000456, '074b'])]
    #[TestWith(['000500', 0.0005, '0800'])]
    #[TestWith(['000999', 0.000999, '0ffb'])]
    #[TestWith(['999999', 0.999999, '0ffb'])]
    public function testFractionOfTheMillisecond(string $microseconds, float $fractionOfSecond, string $expected): void
    {
        $this->times(1700000000 + $fractionOfSecond);

        $this->assertSame($expected, substr($this->create(), 12, 4));
        $this->assertSame($expected, substr($this->createFor('@1700000000.' . $microseconds), 12, 4));
    }

    #[TestWith([1700000000.1234567, '074f'])]
    #[TestWith([1700000000.1234562, '074b'])]
    public function testSystemTimeRoundsToTheNearestMicrosecond(float $microtime, string $fraction): void
    {
        $this->times($microtime);

        $this->assertSame('018bcfe5687b' . $fraction, substr($this->create(), 0, 16));
    }

    public function testSystemTimeRoundsToTheNearestMicrosecondForALaterUlid(): void
    {
        $this->times(1700000000.1234562, 1700000000.1234562, 1700000000.1234562, 1700000000.1234567);

        $this->create();
        $this->create();

        $this->assertSame('018bcfe5687b' . '074b' . '0000000000000002', $this->create());
        $this->assertSame('018bcfe5687b' . '074f' . '0000000000000003', $this->create());
    }

    public function testCounterStartsWithItsFirstTwoBitsCleared(): void
    {
        $this->times(1700000000.0);
        $this->randomBytes(fill: "\xff");

        $this->assertSame(self::TIMESTAMP . '0000' . '3fffffffffffffff', $this->create());
    }

    public function testVersionAndVariantBitsAreZero(): void
    {
        ReplacedFunctions::reset();

        $factory = new UlidFactory();
        $dateTime = new DateTimeImmutable('@1700000000.999999');

        for ($i = 0; $i < 1000; $i++) {
            foreach ([$factory->create(), $factory->createFromDateTime($dateTime)] as $ulid) {
                $this->assertSame("\x00", $ulid->toBytes()[6] & "\xf0");
                $this->assertSame("\x00", $ulid->toBytes()[8] & "\xc0");
            }
        }
    }

    public function testBytesIncreaseWhenTheSystemTimeStandsStill(): void
    {
        $this->times(1700000000.0);
        $this->randomBytes(random: true);

        $previous = $this->create();

        for ($i = 0; $i < 10000; $i++) {
            $bytes = $this->create();
            $this->assertTrue($previous < $bytes);
            $this->assertSame(self::TIMESTAMP, substr($bytes, 0, 12));
            $previous = $bytes;
        }
    }

    public function testBytesIncreaseWhenTheSystemTimeMovesBackward(): void
    {
        $this->times(1700000000.0, 1699999999.5, 1600000000.0, 0.0, -5.0, 1700000000.0);
        $this->randomBytes(random: true);

        $previous = $this->create();

        for ($i = 0; $i < 5; $i++) {
            $bytes = $this->create();
            $this->assertTrue($previous < $bytes);
            $this->assertSame(self::TIMESTAMP, substr($bytes, 0, 12));
            $previous = $bytes;
        }
    }

    public function testBytesIncreaseWhenTheSystemTimeMovesBackwardByMicroseconds(): void
    {
        // Each time is within 10 microseconds of the one before it, and the
        // third and fourth are in the millisecond before the first.
        $this->times(1700000000.000002, 1700000000.000001, 1699999999.999998, 1699999999.999990, 1700000000.000000);

        // A batch of zero bytes makes every increase 1.
        $this->assertSame(self::TIMESTAMP . '0008' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0008' . '0000000000000001', $this->create());
        $this->assertSame(self::TIMESTAMP . '0008' . '0000000000000002', $this->create());
        $this->assertSame(self::TIMESTAMP . '0008' . '0000000000000003', $this->create());
        $this->assertSame(self::TIMESTAMP . '0008' . '0000000000000004', $this->create());
    }

    public function testBytesUseALargerFractionInTheSameMillisecond(): void
    {
        $this->times(1700000000.0001, 1700000000.0009, 1700000000.0005);

        $this->assertSame(self::TIMESTAMP . '0199' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0e66' . '0000000000000001', $this->create());
        $this->assertSame(self::TIMESTAMP . '0e66' . '0000000000000002', $this->create());
    }

    public function testBytesUseALargerFractionWhenTheSystemTimeMovesByMicroseconds(): void
    {
        $this->times(
            1700000000.000100,
            1700000000.000100,
            1700000000.000105,
            1700000000.000103,
            1700000000.000113,
            1700000000.000123,
        );

        $this->assertSame(self::TIMESTAMP . '0199' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0199' . '0000000000000001', $this->create());
        $this->assertSame(self::TIMESTAMP . '01ae' . '0000000000000002', $this->create());
        $this->assertSame(self::TIMESTAMP . '01ae' . '0000000000000003', $this->create());
        $this->assertSame(self::TIMESTAMP . '01ce' . '0000000000000004', $this->create());
        $this->assertSame(self::TIMESTAMP . '01f7' . '0000000000000005', $this->create());
    }

    public function testBytesStartANewCounterInALaterMillisecond(): void
    {
        $this->times(1700000000.0, 1700000000.0, 1700000000.001);

        $this->create();

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());
        $this->assertSame('018bcfe56801' . '0000' . '0000000000000000', $this->create());
    }

    public function testBytesStartANewCounterInALaterMillisecondMicrosecondsAway(): void
    {
        $this->times(1700000000.000995, 1700000000.000995, 1700000000.000995, 1700000000.001001);
        $this->randomBytes([8 => "\x00\x00\x00\x00\x00\x00\x00\x07"]);

        $this->create();
        $this->create();

        $this->assertSame(self::TIMESTAMP . '0feb' . '0000000000000009', $this->create());
        $this->assertSame('018bcfe56801' . '0004' . '0000000000000007', $this->create());
        $this->assertSame([8, 64, 8], $this->requests);
    }

    public function testCounterOverflowStepsTheFractionAndThenTheMillisecond(): void
    {
        $this->times(1700000000.000999);
        $this->randomBytes(fill: "\xff");

        $this->assertSame(self::TIMESTAMP . '0ffb' . '3fffffffffffffff', $this->create());
        $this->assertSame(self::TIMESTAMP . '0ffc' . '3fffffffffffffff', $this->create());
        $this->assertSame(self::TIMESTAMP . '0ffd' . '3fffffffffffffff', $this->create());
        $this->assertSame(self::TIMESTAMP . '0ffe' . '3fffffffffffffff', $this->create());
        $this->assertSame(self::TIMESTAMP . '0fff' . '3fffffffffffffff', $this->create());
        $this->assertSame('018bcfe56801' . '0000' . '3fffffffffffffff', $this->create());
        $this->assertSame('018bcfe56801' . '0001' . '3fffffffffffffff', $this->create());
    }

    public function testBytesIncreaseWhenCounterOverflowsEveryTime(): void
    {
        $this->times(1700000000.0);
        $this->randomBytes(fill: "\xff");

        $previous = $this->create();

        for ($i = 0; $i < 10000; $i++) {
            $bytes = $this->create();
            $this->assertTrue($previous < $bytes);
            $previous = $bytes;
        }

        // 10000 steps of the fraction are two whole milliseconds and 1808 more.
        $this->assertSame('018bcfe56802' . '0710', substr($previous, 0, 16));
    }

    public function testCounterMayReachItsLargestValue(): void
    {
        $this->times(1700000000.0);
        $this->randomBytes([8 => "\x3f\xff\xff\xff\xff\xff\xff\xfc"]);

        $this->assertSame(self::TIMESTAMP . '0000' . '3ffffffffffffffc', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '3ffffffffffffffd', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '3ffffffffffffffe', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '3fffffffffffffff', $this->create());
        $this->assertSame(self::TIMESTAMP . '0001' . '3ffffffffffffffc', $this->create());
    }

    public function testCounterMayReachItsLargestValueOnItsFirstIncrease(): void
    {
        $this->times(1700000000.0);
        $this->randomBytes([8 => "\x3f\xff\xff\xff\xff\xff\xff\xfe"]);

        $this->assertSame(self::TIMESTAMP . '0000' . '3ffffffffffffffe', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '3fffffffffffffff', $this->create());
        $this->assertSame(self::TIMESTAMP . '0001' . '3ffffffffffffffe', $this->create());
    }

    public function testMovingToTheNextMillisecondStartsANewCounter(): void
    {
        $counter = 0x3fffffffffffffff;

        ReplacedFunctions::replace(
            'random_bytes',
            static function (int $length) use (&$counter): string {
                return $length === 8 ? pack('J', $counter--) : str_repeat("\xff", $length);
            },
        );

        $this->times(1700000000.000999);

        for ($i = 0; $i < 5; $i++) {
            $this->create();
        }

        $this->assertSame('018bcfe56801' . '0000' . '3ffffffffffffffa', $this->create());
    }

    public function testBytesForARepeatedDateTimeIncrease(): void
    {
        $this->randomBytes(random: true);

        $previous = $this->createFor('@1700000000');

        for ($i = 0; $i < 10000; $i++) {
            $bytes = $this->createFor('@1700000000');
            $this->assertTrue($previous < $bytes);
            $this->assertSame(self::TIMESTAMP, substr($bytes, 0, 12));
            $previous = $bytes;
        }
    }

    public function testBytesForARepeatedDateTimeIncreaseWhenCounterOverflowsEveryTime(): void
    {
        $this->randomBytes(fill: "\xff");

        $previous = $this->createFor('@1700000000');

        for ($i = 0; $i < 10000; $i++) {
            $bytes = $this->createFor('@1700000000');
            $this->assertTrue($previous < $bytes);
            $previous = $bytes;
        }

        $this->assertSame('018bcfe56802' . '0710', substr($previous, 0, 16));
    }

    public function testBytesForADifferentDateTimeStartANewCounter(): void
    {
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->createFor('@1700000000'));
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->createFor('@1700000000'));
        $this->assertSame('0174876e8000' . '0000' . '0000000000000000', $this->createFor('@1600000000'));
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->createFor('@1700000000'));
    }

    public function testBytesForAnotherMicrosecondOfTheSameMillisecondStartANewCounter(): void
    {
        $this->assertSame(self::TIMESTAMP . '0199' . '0000000000000000', $this->createFor('@1700000000.000100'));
        $this->assertSame(self::TIMESTAMP . '0199' . '0000000000000001', $this->createFor('@1700000000.000100'));
        $this->assertSame(self::TIMESTAMP . '0e66' . '0000000000000000', $this->createFor('@1700000000.000900'));
    }

    public function testBytesForTheSameFractionOfAnotherMillisecondStartANewCounter(): void
    {
        $this->assertSame(self::TIMESTAMP . '0199' . '0000000000000000', $this->createFor('@1700000000.000100'));
        $this->assertSame('018bcfe56801' . '0199' . '0000000000000000', $this->createFor('@1700000000.001100'));
    }

    public function testARepeatedDateTimeContinuesFromAStepOfItsTimestamp(): void
    {
        $this->randomBytes(fill: "\xff");

        // The counter has no room, so the second call moves the fraction
        // forward, and the third still counts as a repeat of the first.
        $this->assertSame(self::TIMESTAMP . '0199' . '3fffffffffffffff', $this->createFor('@1700000000.000100'));
        $this->assertSame(self::TIMESTAMP . '019a' . '3fffffffffffffff', $this->createFor('@1700000000.000100'));
        $this->assertSame(self::TIMESTAMP . '019b' . '3fffffffffffffff', $this->createFor('@1700000000.000100'));
    }

    public function testDateTimeDoesNotChangeBytesForTheSystemTime(): void
    {
        $this->times(1700000000.0);

        $first = $this->create();
        $future = $this->createFor('2100-01-01 00:00:00 +00:00');
        $past = $this->createFor('2000-01-01 00:00:00 +00:00');
        $second = $this->create();

        $this->assertSame('03bb2cc3d800', substr($future, 0, 12));
        $this->assertSame('00dc6acfac00', substr($past, 0, 12));
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $first);
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $second);
    }

    public function testStepPastTheLastMillisecondThrowsForTheSystemTime(): void
    {
        // A float this large cannot hold every microsecond, so the test
        // steps the fraction until it is at its largest value.
        $this->times(281474976710.6559);
        $this->randomBytes(fill: "\xff");

        $bytes = $this->create();

        for ($i = 0; $i < 4096 && substr($bytes, 12, 4) !== '0fff'; $i++) {
            $bytes = $this->create();
        }

        $this->assertSame('ffffffffffff' . '0fff' . '3fffffffffffffff', $bytes);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage('The timestamp cannot move past 10889-08-02 05:31:50.655 UTC');

        $this->create();
    }

    public function testStepPastTheLastMillisecondThrowsForADateTime(): void
    {
        $this->randomBytes(fill: "\xff");

        for ($i = 0; $i < 4; $i++) {
            $this->createFor('@281474976710.655999');
        }

        $this->assertSame('ffffffffffff' . '0fff' . '3fffffffffffffff', $this->createFor('@281474976710.655999'));

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage('The timestamp cannot move past 10889-08-02 05:31:50.655 UTC');

        $this->createFor('@281474976710.655999');
    }

    #[TestWith([-0.000001])]
    #[TestWith([-0.5])]
    #[TestWith([-1.0])]
    #[TestWith([-8999999999999.0])]
    public function testThrowsWhenTheSystemTimeIsBeforeTheRange(float $microtime): void
    {
        $this->times($microtime);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is before 1970-01-01 00:00:00.000 UTC, the first time the factory can use',
        );

        $this->create();
    }

    #[TestWith([281474976710.656])]
    #[TestWith([281474976711.0])]
    #[TestWith([8999999999999.0])]
    public function testThrowsWhenTheSystemTimeIsAfterTheRange(float $microtime): void
    {
        $this->times($microtime);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is after 10889-08-02 05:31:50.655 UTC, the last time the factory can use',
        );

        $this->create();
    }

    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    #[TestWith([9000000000000.0, '9000000000000.0'])]
    #[TestWith([-9000000000000.0, '-9000000000000.0'])]
    #[TestWith([1.0e300, '1.0E+300'])]
    public function testThrowsWhenTheSystemTimeIsNotATime(float $microtime, string $received): void
    {
        $this->times(1700000000.0, 1700000000.0, 1700000000.0, $microtime);

        // The check is made on every call, not only when a sequence starts,
        // and also after calls that took the short way.
        $this->create();
        $this->create();
        $this->create();

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The system must return the current time as a count of seconds; received ' . $received,
        );

        $this->create();
    }

    public function testThrowsWhenTheFirstSystemTimeIsNotATime(): void
    {
        $this->times(NAN);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage('The system must return the current time as a count of seconds; received NAN');

        $this->create();
    }

    public function testThrowsWhenTheSystemTimeMovesPastTheRange(): void
    {
        $this->times(1700000000.0, 281474976710.656);

        $this->create();

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is after 10889-08-02 05:31:50.655 UTC, the last time the factory can use',
        );

        $this->create();
    }

    public function testSystemTimeBeforeTheRangeContinuesAnEarlierSequence(): void
    {
        $this->times(1700000000.0, -5.0, -0.000001);

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000002', $this->create());
    }

    public function testBytesAtTheLimitsOfTheRangeForTheSystemTime(): void
    {
        $this->times(0.0, 281474976710.655);

        $this->assertSame('000000000000', substr($this->create(), 0, 12));
        $this->assertSame('ffffffffffff', substr($this->create(), 0, 12));
    }

    #[TestWith(['1969-12-31 23:59:59.999999 +00:00'])]
    #[TestWith(['1969-12-31 23:59:59.500 +00:00'])]
    #[TestWith(['1960-06-01 12:00:00.000 +00:00'])]
    public function testThrowsForADateTimeBeforeTheRange(string $dateTime): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Timestamp may not be earlier than the Unix Epoch');

        $this->createFor($dateTime);
    }

    #[TestWith(['@281474976710.656', '10889-08-02 05:31:50.656000 +00:00'])]
    #[TestWith(['@281474976711', '10889-08-02 05:31:51.000000 +00:00'])]
    #[TestWith(['@316516464000', '12000-01-04 00:00:00.000000 +00:00'])]
    #[TestWith(['@9999999999999999', '316889355-01-25 17:46:39.000000 +00:00'])]
    public function testThrowsForADateTimeAfterTheRange(string $dateTime, string $received): void
    {
        try {
            (new UlidFactory())->createFromDateTime(new DateTimeImmutable($dateTime));
            $this->fail('The ULID factory accepted the date-time');
        } catch (InvalidArgument $exception) {
            $this->assertSame(
                'The date exceeds the maximum value allowed for ULIDs: ' . $received,
                $exception->getMessage(),
            );
        }

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date exceeds the maximum value allowed for Unix Epoch time UUIDs: ' . $received,
        );

        (new UuidV7Factory())->create(new DateTimeImmutable($dateTime));
    }

    #[TestWith(['1970-01-01 00:00:00.000 +00:00', '000000000000'])]
    #[TestWith(['1970-01-01 00:00:00.001 +00:00', '000000000001'])]
    #[TestWith(['@281474976710.655', 'ffffffffffff'])]
    #[TestWith(['@281474976710.655999', 'ffffffffffff'])]
    public function testBytesAtTheLimitsOfTheRangeForADateTime(string $dateTime, string $expectedTimestamp): void
    {
        $this->assertSame($expectedTimestamp, substr($this->createFor($dateTime), 0, 12));
    }

    public function testIncreasesUseEachNumberOfABatchOnce(): void
    {
        $batch = '';

        for ($i = 0; $i < 64; $i++) {
            $batch .= chr($i);
        }

        $this->times(1700000000.0);
        $this->randomBytes([64 => $batch]);

        // No batch is drawn until a counter is first increased.
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->create());
        $this->assertSame([8], $this->requests);

        $this->assertSame(self::TIMESTAMP . '0000' . '000000000033373c', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '00000000005a626c', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000758190', $this->create());
        $this->assertSame([8, 64], $this->requests);

        for ($i = 0; $i < 17; $i++) {
            $this->create();
        }

        // The batch has 21 numbers, and this is the last of them.
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000002898da4', $this->create());
        $this->assertSame([8, 64], $this->requests);

        // The next increase draws a new batch.
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000002bcc4e0', $this->create());
        $this->assertSame([8, 64, 64], $this->requests);
    }

    public function testARepeatedDateTimeUsesTheSameBatchAsTheSystemTime(): void
    {
        $batch = '';

        for ($i = 0; $i < 64; $i++) {
            $batch .= chr($i);
        }

        $this->times(1700000000.0);
        $this->randomBytes([64 => $batch]);

        $this->create();
        $this->createFor('@1600000000');

        $this->assertSame(self::TIMESTAMP . '0000' . '000000000033373c', $this->create());
        $this->assertSame('0174876e8000' . '0000' . '0000000000272b30', $this->createFor('@1600000000'));
        $this->assertSame(self::TIMESTAMP . '0000' . '00000000004e5660', $this->create());
        $this->assertSame([8, 8, 64], $this->requests);
    }

    public function testIncrementsBuiltFromHighBytesIgnoreTheOtherBytes(): void
    {
        $this->times(1700000000.123456);
        $this->randomBytes([8 => "\x00\x00\x00\x00\x00\x00\x00\x00", 64 => str_repeat("\x00\x01\x01\x00", 16)]);

        $previous = (int) hexdec(substr($this->create(), 16));

        for ($i = 0; $i < 5; $i++) {
            $counter = (int) hexdec(substr($this->create(), 16));

            $this->assertSame($previous + 1, $counter);

            $previous = $counter;
        }
    }

    public function testProcessIdentifierIsReadForTheFirstUlidOnlyWhileTheTimeStaysWithin10Microseconds(): void
    {
        $this->times(
            1700000000.000100,
            1700000000.000090,
            1700000000.000100,
            1700000000.000110,
            1700000000.000100,
            1700000000.000105,
        );

        for ($i = 0; $i < 6; $i++) {
            $this->create();
        }

        $this->assertSame(1, $this->getmypidCalls);
    }

    public function testProcessIdentifierIsReadWhenTheTimeMovesForwardMoreThan10Microseconds(): void
    {
        $this->times(1700000000.000100, 1700000000.000111);

        $this->create();
        $this->create();

        $this->assertSame(2, $this->getmypidCalls);
    }

    public function testProcessIdentifierIsReadWhenTheTimeMovesBackwardMoreThan10Microseconds(): void
    {
        $this->times(1700000000.000100, 1700000000.000089);

        $this->create();
        $this->create();

        $this->assertSame(2, $this->getmypidCalls);
    }

    public function testProcessIdentifierIsMeasuredFromTheTimeLastRead(): void
    {
        // Each time is 6 microseconds after the one before it, so none is
        // more than 10 microseconds after the time last read.
        $this->times(1700000000.000100, 1700000000.000106, 1700000000.000112, 1700000000.000118);

        for ($i = 0; $i < 4; $i++) {
            $this->create();
        }

        $this->assertSame(1, $this->getmypidCalls);
    }

    public function testChangedProcessIdentifierStepsEachSequenceAndDrawsANewBatch(): void
    {
        $this->times(1700000000.000000, 1700000000.000000, 1700000000.000020, 1700000000.000020);
        $this->processIds(100, 100, 200);

        // In the first process, each sequence starts and then increases.
        $this->create();
        $this->createFor('@1600000000');
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());
        $this->assertSame('0174876e8000' . '0000' . '0000000000000001', $this->createFor('@1600000000'));
        $this->assertSame([8, 8, 64], $this->requests);

        // In the second process, each sequence steps the first time it would
        // have increased, and gets a new counter.
        $this->assertSame(self::TIMESTAMP . '0052' . '0000000000000000', $this->create());
        $this->assertSame([8, 8, 64, 8], $this->requests);
        $this->assertSame('0174876e8000' . '0001' . '0000000000000000', $this->createFor('@1600000000'));
        $this->assertSame([8, 8, 64, 8, 8], $this->requests);

        // The next increase draws a new batch of random numbers.
        $this->assertSame(self::TIMESTAMP . '0052' . '0000000000000001', $this->create());
        $this->assertSame([8, 8, 64, 8, 8, 64], $this->requests);
        $this->assertSame('0174876e8000' . '0001' . '0000000000000001', $this->createFor('@1600000000'));
        $this->assertSame([8, 8, 64, 8, 8, 64], $this->requests);
    }

    public function testChangedProcessIdentifierIsNotNoticedWithin10Microseconds(): void
    {
        $this->times(1700000000.000000, 1700000000.000000, 1700000000.000010, 1700000000.000021);
        $this->processIds(100, 200);

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());
        $this->assertSame(self::TIMESTAMP . '0028' . '0000000000000002', $this->create());
        $this->assertSame([8, 64], $this->requests);

        // The time has moved 11 microseconds, so the identifier is read, and
        // the new process steps the sequence.
        $this->assertSame(self::TIMESTAMP . '0057' . '0000000000000000', $this->create());
        $this->assertSame([8, 64, 8], $this->requests);
    }

    public function testARepeatedDateTimeReadsTheProcessIdentifierEveryTime(): void
    {
        $this->processIds(100, 100, 200);

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->createFor('@1700000000'));
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->createFor('@1700000000'));
        $this->assertSame(self::TIMESTAMP . '0001' . '0000000000000000', $this->createFor('@1700000000'));
        $this->assertSame(3, $this->getmypidCalls);
    }

    public function testANewDateTimeDoesNotReadTheProcessIdentifierAgain(): void
    {
        $this->createFor('@1700000000');
        $this->createFor('@1600000000');
        $this->createFor('@1700000000');

        $this->assertSame(1, $this->getmypidCalls);
    }

    public function testAProcessFoundForARepeatedDateTimeStepsTheSequenceForTheSystemTime(): void
    {
        $this->times(1700000000.0);
        $this->processIds(100, 200);

        $this->create();
        $this->createFor('@1600000000');
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000002', $this->create());

        $this->assertSame('0174876e8000' . '0001' . '0000000000000000', $this->createFor('@1600000000'));

        // The time has not moved, but the identifier read for the date-time
        // shows that another process started the counter.
        $this->assertSame(self::TIMESTAMP . '0001' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0001' . '0000000000000001', $this->create());
        $this->assertSame([8, 8, 64, 8, 8, 64], $this->requests);
    }

    public function testAProcessFoundForARepeatedDateTimeStepsTheSequenceForTheSystemTimeAfterANewBatch(): void
    {
        $this->times(1700000000.0);
        $this->processIds(100, 200);

        $this->create();
        $this->createFor('@1600000000');
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());

        // The second process steps the sequence for the date-time and then
        // draws its own batch.
        $this->assertSame('0174876e8000' . '0001' . '0000000000000000', $this->createFor('@1600000000'));
        $this->assertSame('0174876e8000' . '0001' . '0000000000000001', $this->createFor('@1600000000'));
        $this->assertSame([8, 8, 64, 8, 64], $this->requests);

        // The batch is the second process's, but the counter for the
        // system's time is still the first one's.
        $this->assertSame(self::TIMESTAMP . '0001' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0001' . '0000000000000001', $this->create());
        $this->assertSame([8, 8, 64, 8, 64, 8], $this->requests);
    }

    public function testProcessIdentifierIsReadForTheSystemTimeAfterADateTimeReadIt(): void
    {
        $this->times(1700000000.0);

        $this->createFor('@1600000000');
        $this->assertSame(1, $this->getmypidCalls);

        $this->create();
        $this->assertSame(2, $this->getmypidCalls);
    }

    public function testProcessIdentifierIsReadForTheFirstSystemTimeHoweverCloseItIsToTheUnixEpoch(): void
    {
        $this->times(0.000005);

        $this->createFor('@1600000000');
        $this->create();

        $this->assertSame(2, $this->getmypidCalls);
    }

    public function testAnotherProcessFoundWhenTheBatchIsUsedUpStepsTheSequence(): void
    {
        $times = array_fill(0, 22, 1700000000.0);
        $times[] = 1700000000.000020;

        $this->times(...$times);
        $this->processIds(100, 200);

        // The first ULID starts the counter, and the next 21 use every number
        // of the batch.
        for ($i = 0; $i < 21; $i++) {
            $this->create();
        }

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000015', $this->create());
        $this->assertSame(self::TIMESTAMP . '0052' . '0000000000000000', $this->create());
        $this->assertSame([8, 64, 8], $this->requests);
    }

    public function testADateTimeRecordsThatTheProcessIdentifierCannotBeReadWhenGetmypidIsMissing(): void
    {
        ReplacedFunctions::remove('getmypid');

        $this->createFor('@1600000000');

        $this->assertFalse(MonotonicState::shared()->processId);
    }

    public function testANewSystemTimeInAnotherProcessKeepsTheBatchFromBeingUsed(): void
    {
        $this->times(1700000000.0, 1700000000.0, 1700000000.0, 1700000000.000050);
        $this->processIds(100, 200);

        $this->create();
        $this->create();
        $this->create();

        // The identifier is read again, and the new process draws its own
        // counter and, for its next increase, its own batch.
        $this->assertSame(self::TIMESTAMP . '00cd' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '00cd' . '0000000000000001', $this->create());
        $this->assertSame([8, 64, 8, 64], $this->requests);
    }

    public function testProcessIdentifierThatCannotBeReadChangesNothing(): void
    {
        $this->times(1700000000.0);
        ReplacedFunctions::replace('getmypid', static fn (): bool => false);

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000002', $this->create());
        $this->assertSame([8, 64], $this->requests);
    }

    public function testProcessIdentifierIsNotReadWhenGetmypidIsMissing(): void
    {
        $this->times(1700000000.0, 1700000000.5);
        ReplacedFunctions::remove('getmypid');

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->create());
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $this->createFor('@1700000000'));
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->createFor('@1700000000'));
        $this->assertSame('018bcfe569f4' . '0000' . '0000000000000000', $this->create());
        $this->assertFalse(MonotonicState::shared()->processId);
    }

    public function testThrowsWhenTheRandomSourceFailsForACounter(): void
    {
        $failure = new RandomException('No random bytes');

        $this->times(1700000000.0);
        ReplacedFunctions::throws('random_bytes', $failure);

        try {
            $this->create();
            $this->fail('The factory created a ULID without random bytes');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testThrowsWhenTheRandomSourceFailsForABatch(): void
    {
        $failure = new RandomException('No random bytes');

        $this->times(1700000000.0);
        $this->create();
        ReplacedFunctions::throws('random_bytes', $failure);

        try {
            $this->create();
            $this->fail('The factory created a ULID without random bytes');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }

        // The counter did not change, so the next ULID follows the first.
        $this->randomBytes();
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', $this->create());
    }

    public function testThrowsWhenTheRandomSourceFailsForAStep(): void
    {
        $failure = new RandomException('No random bytes');

        $this->times(1700000000.0, 1700000000.000020);
        $this->processIds(100, 200);
        $this->create();
        ReplacedFunctions::throws('random_bytes', $failure);

        try {
            $this->create();
            $this->fail('The factory created a ULID without random bytes');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }

        // The sequence still has the counter of the first process, so the
        // next ULID steps it again and gets a new counter.
        $this->randomBytes();
        $this->assertSame(self::TIMESTAMP . '0053' . '0000000000000000', $this->create());
    }

    public function testFactoriesShareOneSequence(): void
    {
        $this->times(1700000000.0);

        $ulids = new UlidFactory();
        $otherUlids = new UlidFactory();
        $uuids = new UuidV7Factory();

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', bin2hex($ulids->create()->toBytes()));
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000001', bin2hex($otherUlids->create()->toBytes()));
        $this->assertSame(self::TIMESTAMP . '7000' . '8000000000000002', bin2hex($uuids->create()->toBytes()));
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000003', bin2hex($ulids->create()->toBytes()));
    }

    public function testFactoriesShareOneSequenceForARepeatedDateTime(): void
    {
        $dateTime = new DateTimeImmutable('@1700000000');

        $first = bin2hex((new UlidFactory())->createFromDateTime($dateTime)->toBytes());
        $second = bin2hex((new UuidV7Factory())->create($dateTime)->toBytes());
        $third = bin2hex((new UlidFactory())->createFromDateTime($dateTime)->toBytes());

        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000000', $first);
        $this->assertSame(self::TIMESTAMP . '7000' . '8000000000000001', $second);
        $this->assertSame(self::TIMESTAMP . '0000' . '0000000000000002', $third);
    }

    public function testSharedStateIsOneObject(): void
    {
        $this->assertSame(MonotonicState::shared(), MonotonicState::shared());
    }

    public function testBytesForTheRealSystemTimeIncrease(): void
    {
        ReplacedFunctions::reset();

        $factory = new UlidFactory();
        $previous = $factory->create()->toBytes();

        for ($i = 0; $i < 10000; $i++) {
            $bytes = $factory->create()->toBytes();
            $this->assertSame(16, strlen($bytes));
            $this->assertTrue($previous < $bytes);
            $previous = $bytes;
        }
    }

    /**
     * Returns the bytes of a new ULID for the system's time, in hexadecimal
     */
    private function create(): string
    {
        return bin2hex((new UlidFactory())->create()->toBytes());
    }

    /**
     * Returns the bytes of a new ULID for the date-time, in hexadecimal
     */
    private function createFor(string $dateTime): string
    {
        return bin2hex((new UlidFactory())->createFromDateTime(new DateTimeImmutable($dateTime))->toBytes());
    }

    /**
     * Makes getmypid() return each identifier in turn, and then the last one
     * again, and counts its calls
     */
    private function processIds(int $processId, int ...$later): void
    {
        ReplacedFunctions::replace('getmypid', function () use (&$processId, &$later): int {
            $this->getmypidCalls++;
            $current = $processId;

            if ($later !== []) {
                $processId = array_shift($later);
            }

            return $current;
        });
    }

    /**
     * Makes random_bytes() return the given bytes for a length that has them,
     * bytes of the fill character or zero bytes for any other length, or
     * PHP's own random bytes, and records each length asked for
     *
     * @param array<int, string> $byLength
     */
    private function randomBytes(array $byLength = [], string $fill = "\x00", bool $random = false): void
    {
        ReplacedFunctions::replace(
            'random_bytes',
            function (int $length) use ($byLength, $fill, $random): string {
                $this->requests[] = $length;

                if ($random) {
                    /** @var int<1, max> $length */
                    return random_bytes($length);
                }

                return $byLength[$length] ?? str_repeat($fill, $length);
            },
        );
    }

    /**
     * Makes microtime() return each time in turn, and then the last one again
     */
    private function times(float $time, float ...$later): void
    {
        ReplacedFunctions::returns('microtime', $time, ...$later);
    }
}
