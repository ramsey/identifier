<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake\Internal;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Snowflake\Epoch;
use Ramsey\Identifier\Snowflake\Internal\Integer64;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Test\Identifier\TestCase;

use const PHP_INT_MAX;
use const PHP_INT_MIN;

class TimeTest extends TestCase
{
    /**
     * @param numeric-string $snowflake
     */
    #[DataProvider('getDateTimeForBitsProvider')]
    public function testGetDateTimeForBits(
        string $snowflake,
        int $epochOffset,
        int $rightShifts,
        string $expectedTime,
    ): void {
        $this->assertSame(
            $expectedTime,
            Time::getDateTimeForBits(self::bits($snowflake), $epochOffset, $rightShifts)->format('Y-m-d H:i:s.u'),
        );
    }

    /**
     * @return list<array{snowflake: string, epochOffset: int | string, rightShifts: int, expectedTime: string}>
     */
    public static function getDateTimeForBitsProvider(): array
    {
        return [
            [
                'snowflake' => '1541815603606036480',
                'epochOffset' => Epoch::Twitter->value,
                'rightShifts' => 22,
                'expectedTime' => '2022-06-28 16:07:40.105000',
            ],
            [
                'snowflake' => '1585489802600888797',
                'epochOffset' => Epoch::Twitter->value,
                'rightShifts' => 22,
                'expectedTime' => '2022-10-27 04:33:20.573000',
            ],
            [
                'snowflake' => '6991255492144641159',
                'epochOffset' => 0,
                'rightShifts' => 22,
                'expectedTime' => '2022-10-27 04:33:20.573000',
            ],
            [
                'snowflake' => '2958557661194367726',
                'epochOffset' => Epoch::Instagram->value,
                'rightShifts' => 23,
                'expectedTime' => '2022-10-27 21:52:58.607000',
            ],
            [
                'snowflake' => '175928847299117063',
                'epochOffset' => Epoch::Discord->value,
                'rightShifts' => 22,
                'expectedTime' => '2016-04-30 11:18:25.796000',
            ],
        ];
    }

    /**
     * @param numeric-string $value
     */
    #[TestWith(['9223372036854775807', 22, '292279064-04-23 23:00:31.358'])]
    #[TestWith(['9223372036854775808', 22, '292279064-04-23 23:00:31.359'])]
    #[TestWith(['9223372036854775807', 0, '584556019-04-03 14:25:51.614'])]
    #[TestWith(['18446744073709551615', 0, '876833043-11-18 21:38:47.422'])]
    public function testGetDateTimeForBitsWhenTheSumIsGreaterThanTheLargestNativeInteger(
        string $value,
        int $rightShifts,
        string $expected,
    ): void {
        $this->assertSame(
            $expected,
            Time::getDateTimeForBits(self::bits($value), PHP_INT_MAX, $rightShifts)->format('Y-m-d H:i:s.v'),
        );
    }

    public function testGetDateTimeForBitsOneMillisecondPastTheLargestNativeInteger(): void
    {
        $this->assertSame(
            '9223372036854775.808',
            Time::getDateTimeForBits(2, PHP_INT_MAX - 1, 0)->format('U.v'),
        );
    }

    /**
     * @param int<0, max> | numeric-string $value
     */
    #[DataProvider('negativeRightShiftsProvider')]
    public function testGetDateTimeForBitsThrowsExceptionForNegativeRightShifts(int | string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The number of right shifts must not be negative; received -1');

        Time::getDateTimeForBits(self::bits($value), 0, -1);
    }

    /**
     * @return list<array{value: int<0, max> | numeric-string}>
     */
    public static function negativeRightShiftsProvider(): array
    {
        return [
            ['value' => 5],
            ['value' => '18446744073709551615'],
        ];
    }

    /**
     * @param int<0, max> | numeric-string $value
     */
    #[DataProvider('largeRightShiftsProvider')]
    public function testGetDateTimeForBitsWithLargeRightShifts(
        int | string $value,
        int $epochOffset,
        int $rightShifts,
        string $expected,
    ): void {
        $this->assertSame(
            $expected,
            Time::getDateTimeForBits(self::bits($value), $epochOffset, $rightShifts)->format('Y-m-d H:i:s.v'),
        );
    }

    /**
     * @return list<array{value: int<0, max> | numeric-string, epochOffset: int, rightShifts: int, expected: string}>
     */
    public static function largeRightShiftsProvider(): array
    {
        $cases = [];

        foreach ([5, PHP_INT_MAX, '18446744073709551615'] as $value) {
            foreach ([64, 100, 2147483647, PHP_INT_MAX] as $rightShifts) {
                $cases[] = [
                    'value' => $value,
                    'epochOffset' => 0,
                    'rightShifts' => $rightShifts,
                    'expected' => '1970-01-01 00:00:00.000',
                ];
                $cases[] = [
                    'value' => $value,
                    'epochOffset' => 1500,
                    'rightShifts' => $rightShifts,
                    'expected' => '1970-01-01 00:00:01.500',
                ];
            }
        }

        $cases[] = [
            'value' => '18446744073709551615',
            'epochOffset' => 0,
            'rightShifts' => 63,
            'expected' => '1970-01-01 00:00:00.001',
        ];
        $cases[] = [
            'value' => PHP_INT_MAX,
            'epochOffset' => 0,
            'rightShifts' => 63,
            'expected' => '1970-01-01 00:00:00.000',
        ];

        return $cases;
    }

    #[DataProvider('millisecondsBeforeEpochProvider')]
    public function testGetDateTimeForBitsBeforeUnixEpoch(int $epochOffset, string $expected): void
    {
        $this->assertSame(
            $expected,
            Time::getDateTimeForBits(0, $epochOffset, 0)->format('Y-m-d H:i:s.v'),
        );
        $this->assertSame(
            $expected,
            Time::getDateTimeForBits(0, $epochOffset, 22)->format('Y-m-d H:i:s.v'),
        );
    }

    /**
     * @return list<array{epochOffset: int, expected: string}>
     */
    public static function millisecondsBeforeEpochProvider(): array
    {
        return [
            ['epochOffset' => -1, 'expected' => '1969-12-31 23:59:59.999'],
            ['epochOffset' => -500, 'expected' => '1969-12-31 23:59:59.500'],
            ['epochOffset' => -999, 'expected' => '1969-12-31 23:59:59.001'],
            ['epochOffset' => -1000, 'expected' => '1969-12-31 23:59:59.000'],
            ['epochOffset' => -1001, 'expected' => '1969-12-31 23:59:58.999'],
            ['epochOffset' => -1500, 'expected' => '1969-12-31 23:59:58.500'],
        ];
    }

    public function testGetDateTimeForBitsReturnsDateTimeForMinimumOffset(): void
    {
        $this->assertSame(
            '-292275055-05-16 16:47:04.192',
            Time::getDateTimeForBits(0, PHP_INT_MIN, 22)->format('Y-m-d H:i:s.v'),
        );
    }

    public function testGetDateTimeForBitsReturnsDateTimeForMaximumValueAndOffset(): void
    {
        $this->assertSame(
            '292279133-12-30 14:48:06.910',
            Time::getDateTimeForBits(-1, PHP_INT_MAX, 22)->format('Y-m-d H:i:s.v'),
        );
    }

    #[DataProvider('unixMillisecondsProvider')]
    public function testGetUnixMilliseconds(string $dateTime, int $expected): void
    {
        $this->assertSame($expected, Time::getUnixMilliseconds(new DateTimeImmutable($dateTime)));
    }

    /**
     * @return list<array{dateTime: string, expected: int}>
     */
    public static function unixMillisecondsProvider(): array
    {
        return [
            ['dateTime' => '1970-01-01 00:00:00.000', 'expected' => 0],
            ['dateTime' => '1970-01-01 00:00:00.001', 'expected' => 1],
            ['dateTime' => '2000-01-01 00:00:00.123', 'expected' => 946684800123],
            ['dateTime' => '1969-12-31 23:59:59.999', 'expected' => -1],
            ['dateTime' => '1969-12-31 23:59:59.900', 'expected' => -100],
            ['dateTime' => '1969-12-31 23:59:59.000', 'expected' => -1000],
            ['dateTime' => '1969-12-31 23:59:58.100', 'expected' => -1900],
            ['dateTime' => '1960-06-01 12:00:00.250', 'expected' => -302443199750],
            ['dateTime' => '@9223372036854774', 'expected' => 9223372036854774000],
            ['dateTime' => '@9223372036854775', 'expected' => PHP_INT_MAX],
            ['dateTime' => '@9223372036854776', 'expected' => PHP_INT_MAX],
            ['dateTime' => '@-9223372036854775', 'expected' => -9223372036854775000],
            ['dateTime' => '@-9223372036854776', 'expected' => PHP_INT_MIN],
        ];
    }

    #[TestWith([0, '1970-01-01 00:00:00.000'])]
    #[TestWith([5, '1970-01-01 00:00:00.005'])]
    #[TestWith([1005, '1970-01-01 00:00:01.005'])]
    #[TestWith([946684800123, '2000-01-01 00:00:00.123'])]
    #[TestWith([-1, '1969-12-31 23:59:59.999'])]
    #[TestWith([-500, '1969-12-31 23:59:59.500'])]
    #[TestWith([-995, '1969-12-31 23:59:59.005'])]
    #[TestWith([-1000, '1969-12-31 23:59:59.000'])]
    #[TestWith([-1500, '1969-12-31 23:59:58.500'])]
    #[TestWith([-302443199750, '1960-06-01 12:00:00.250'])]
    public function testGetDateTimeForUnixMilliseconds(int $milliseconds, string $expected): void
    {
        $this->assertSame($expected, Time::getDateTimeForUnixMilliseconds($milliseconds)->format('Y-m-d H:i:s.v'));
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    #[TestWith([-999])]
    #[TestWith([-1000])]
    #[TestWith([-1001])]
    #[TestWith([-302443199750])]
    #[TestWith([946684800123])]
    public function testGetUnixMillisecondsReturnsWhatGetDateTimeForUnixMillisecondsWasGiven(int $milliseconds): void
    {
        $this->assertSame(
            $milliseconds,
            Time::getUnixMilliseconds(Time::getDateTimeForUnixMilliseconds($milliseconds)),
        );
    }

    #[TestWith(['@9223372036854774.999', true], 'the last millisecond counted exactly')]
    #[TestWith(['@9223372036854775.000', false], 'the first millisecond of the last second')]
    #[TestWith(['@9223372036858375.807', false], 'past the largest integer')]
    #[TestWith(['@-9223372036854775.000', true], 'the first millisecond counted exactly')]
    #[TestWith(['@-9223372036854775.001', false], 'the millisecond before it')]
    #[TestWith(['@-9223372036858375.808', false], 'past the smallest integer')]
    #[TestWith(['1970-01-01 00:00:00.000', true], 'the Unix Epoch')]
    public function testHasExactUnixMilliseconds(string $dateTime, bool $expected): void
    {
        $this->assertSame($expected, Time::hasExactUnixMilliseconds(new DateTimeImmutable($dateTime)));
    }

    #[TestWith(['@9223372036854774.999', Time::MAX_EXACT_UNIX_MILLISECONDS])]
    #[TestWith(['@-9223372036854775.000', Time::MIN_EXACT_UNIX_MILLISECONDS])]
    public function testExactLimitsAreTheMillisecondsOfTheirDateTimes(string $dateTime, int $expected): void
    {
        $this->assertSame($expected, Time::getUnixMilliseconds(new DateTimeImmutable($dateTime)));
    }

    #[TestWith([0, 0, '1970-01-01 00:00:00.000000'])]
    #[TestWith([1, 0, '1970-01-01 00:00:00.001000'])]
    #[TestWith([2, 0, '1970-01-01 00:00:00.002000'])]
    #[TestWith([500, 0, '1970-01-01 00:00:00.500000'])]
    #[TestWith([999, 0, '1970-01-01 00:00:00.999000'])]
    #[TestWith([1000, 0, '1970-01-01 00:00:01.000000'])]
    #[TestWith([1, 999, '1970-01-01 00:00:01.000000'])]
    #[TestWith([999, 1, '1970-01-01 00:00:01.000000'])]
    #[TestWith([999, 999, '1970-01-01 00:00:01.998000'])]
    #[TestWith([1500, 2700, '1970-01-01 00:00:04.200000'])]
    #[TestWith([1, -1, '1970-01-01 00:00:00.000000'])]
    #[TestWith([0, -1, '1969-12-31 23:59:59.999000'])]
    #[TestWith([0, -1000, '1969-12-31 23:59:59.000000'])]
    #[TestWith([999, -1999, '1969-12-31 23:59:59.000000'])]
    #[TestWith([1500, -2700, '1969-12-31 23:59:58.800000'])]
    #[TestWith([PHP_INT_MAX, 0, '292278994-08-17 07:12:55.807000'])]
    #[TestWith([PHP_INT_MIN, 0, '292278994-08-17 07:12:55.808000'])]
    #[TestWith([PHP_INT_MIN + 1, 0, '292278994-08-17 07:12:55.809000'])]
    #[TestWith([-2, 0, '584556019-04-03 14:25:51.614000'])]
    #[TestWith([-1, 0, '584556019-04-03 14:25:51.615000'])]
    #[TestWith([-1, 5, '584556019-04-03 14:25:51.620000'])]
    #[TestWith([-1, 385, '584556019-04-03 14:25:52.000000'])]
    #[TestWith([-1, PHP_INT_MAX, '876833043-11-18 21:38:47.422000'])]
    #[TestWith([-1, PHP_INT_MIN, '292278994-08-17 07:12:55.807000'])]
    #[TestWith([0, PHP_INT_MIN, '-292275055-05-16 16:47:04.192000'])]
    public function testGetDateTimeForBitsWithNoBitsBelowTheTimestamp(
        int $bits,
        int $epochOffset,
        string $expected,
    ): void {
        $this->assertSame($expected, Time::getDateTimeForBits($bits, $epochOffset, 0)->format('Y-m-d H:i:s.u'));
    }

    #[TestWith([-1, 1, PHP_INT_MAX])]
    #[TestWith([-1, 2, PHP_INT_MAX >> 1])]
    #[TestWith([-1, 22, 0x3ffffffffff])]
    #[TestWith([-1, 62, 3])]
    #[TestWith([-1, 63, 1])]
    #[TestWith([-1, 64, 0])]
    #[TestWith([-1, 65, 0])]
    #[TestWith([PHP_INT_MIN, 1, 0x4000000000000000])]
    #[TestWith([PHP_INT_MIN, 63, 1])]
    #[TestWith([PHP_INT_MAX, 1, 0x3fffffffffffffff])]
    #[TestWith([PHP_INT_MAX, 62, 1])]
    #[TestWith([PHP_INT_MAX, 63, 0])]
    #[TestWith([6, 1, 3])]
    public function testGetDateTimeForBitsReadsTheTimestampAsAnUnsignedInteger(
        int $bits,
        int $rightShifts,
        int $timestamp,
    ): void {
        $this->assertSame(
            Time::getDateTimeForUnixMilliseconds($timestamp)->format('U.u'),
            Time::getDateTimeForBits($bits, 0, $rightShifts)->format('U.u'),
        );
    }

    /**
     * Returns the 64 bits of an unsigned integer, which are a negative integer
     * when the value is greater than PHP_INT_MAX
     */
    private static function bits(int | string $value): int
    {
        $bits = Integer64::fromDecimal((string) $value);
        self::assertNotNull($bits);

        return $bits;
    }
}
