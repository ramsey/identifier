<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use DateTimeImmutable;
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
}
