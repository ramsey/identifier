<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\UnixTime;
use Ramsey\Test\Identifier\TestCase;

use function sprintf;

use const PHP_INT_MAX;

class UnixTimeTest extends TestCase
{
    #[DataProvider('timesProvider')]
    public function testToDateTime(int $seconds, int $microseconds, string $expected): void
    {
        $dateTime = UnixTime::toDateTime($seconds, $microseconds);

        $this->assertSame($expected, $dateTime->format('Y-m-d H:i:s.u P'));
        $this->assertSame($seconds, $dateTime->getTimestamp());
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function timesProvider(): array
    {
        return [
            'the Unix Epoch' => [0, 0, '1970-01-01 00:00:00.000000 +00:00'],
            'one microsecond' => [0, 1, '1970-01-01 00:00:00.000001 +00:00'],
            'the last microsecond of a second' => [0, 999999, '1970-01-01 00:00:00.999999 +00:00'],
            'the last second of a minute' => [59, 0, '1970-01-01 00:00:59.000000 +00:00'],
            'the first second of a minute' => [60, 0, '1970-01-01 00:01:00.000000 +00:00'],
            'the last second of a day' => [86399, 0, '1970-01-01 23:59:59.000000 +00:00'],
            'the first second of a day' => [86400, 0, '1970-01-02 00:00:00.000000 +00:00'],
            'a leap day' => [951782400, 123456, '2000-02-29 00:00:00.123456 +00:00'],
            'a recent time' => [1645557742, 0, '2022-02-22 19:22:22.000000 +00:00'],
            'a time with milliseconds' => [1664127132, 294000, '2022-09-25 17:32:12.294000 +00:00'],
            'the last second of the year 9999' => [253402300799, 999999, '9999-12-31 23:59:59.999999 +00:00'],
            'the first second of the year 10000' => [253402300800, 0, '10000-01-01 00:00:00.000000 +00:00'],
            'the largest timestamp of 48 bits of milliseconds' => [
                281474976710,
                655000,
                '10889-08-02 05:31:50.655000 +00:00',
            ],
            'one second before the Unix Epoch' => [-1, 0, '1969-12-31 23:59:59.000000 +00:00'],
            'one microsecond before the Unix Epoch' => [-1, 999999, '1969-12-31 23:59:59.999999 +00:00'],
            'the Gregorian epoch' => [-12219292800, 0, '1582-10-15 00:00:00.000000 +00:00'],
        ];
    }

    #[TestWith([0])]
    #[TestWith([1645557742])]
    #[TestWith([-1645557742])]
    #[TestWith([281474976710])]
    #[TestWith([9223372036854775])]
    #[TestWith([-9223372036854775])]
    #[TestWith([PHP_INT_MAX])]
    public function testToDateTimeReturnsTheDateTimeThatPhpReadsFromTheTimestamp(int $seconds): void
    {
        $expected = new DateTimeImmutable('@' . $seconds);
        $dateTime = UnixTime::toDateTime($seconds, 0);

        $this->assertSame($expected->format('U.u e'), $dateTime->format('U.u e'));
        $this->assertEquals($expected, $dateTime);
    }

    public function testToDateTimeReturnsADateTimeOfItsOwnForEachCall(): void
    {
        $first = UnixTime::toDateTime(1645557742, 0);
        $second = UnixTime::toDateTime(1645557742, 0);
        $third = UnixTime::toDateTime(0, 0);

        $this->assertNotSame($first, $second);
        $this->assertEquals($first, $second);
        $this->assertSame('1970-01-01 00:00:00.000000', $third->format('Y-m-d H:i:s.u'));
        $this->assertSame('2022-02-22 19:22:22.000000', $first->format('Y-m-d H:i:s.u'));
    }

    #[TestWith([-1])]
    #[TestWith([1000000])]
    #[TestWith([PHP_INT_MAX])]
    public function testToDateTimeRefusesMicrosecondsThatAreNotPartOfASecond(int $microseconds): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('The microseconds must be 0 to 999999; received %d', $microseconds));

        UnixTime::toDateTime(0, $microseconds);
    }

    #[DataProvider('secondsProvider')]
    public function testToSeconds(DateTimeInterface $dateTime, float $expected): void
    {
        $this->assertSame($expected, UnixTime::toSeconds($dateTime));
    }

    /**
     * @return array<string, array{DateTimeInterface, float}>
     */
    public static function secondsProvider(): array
    {
        return [
            'the Unix Epoch' => [new DateTimeImmutable('1970-01-01 00:00:00 UTC'), 0.0],
            'one microsecond' => [new DateTimeImmutable('1970-01-01 00:00:00.000001 UTC'), 0.000001],
            'a recent time' => [new DateTimeImmutable('@1700000000.123456'), 1700000000.123456],
            'the last microsecond of a second' => [new DateTimeImmutable('@1700000000.999999'), 1700000000.999999],
            'a whole second' => [new DateTimeImmutable('@1700000000'), 1700000000.0],
            'a time in another time zone' => [
                new DateTimeImmutable('2023-11-14 16:13:20.5', new DateTimeZone('America/Chicago')),
                1700000000.5,
            ],
            'a date-time that can change' => [new DateTime('@1700000000.25'), 1700000000.25],
            'one microsecond before the Unix Epoch' => [
                new DateTimeImmutable('1969-12-31 23:59:59.999999 UTC'),
                -0.000001,
            ],
            'half a second before the Unix Epoch' => [new DateTimeImmutable('1969-12-31 23:59:59.5 UTC'), -0.5],
            'one second before the Unix Epoch' => [new DateTimeImmutable('1969-12-31 23:59:59 UTC'), -1.0],
            'a time before the Unix Epoch' => [new DateTimeImmutable('1969-12-31 23:59:58.25 UTC'), -1.75],
            'a time in the year 1900' => [new DateTimeImmutable('1900-01-01 00:00:00.75 UTC'), -2208988799.25],
            'the Gregorian epoch' => [new DateTimeImmutable('1582-10-15 00:00:00 UTC'), -12219292800.0],
        ];
    }
}
