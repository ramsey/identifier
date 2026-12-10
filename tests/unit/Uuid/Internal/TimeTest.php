<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\BadMethodCall;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\TimeBasedUuid;
use Ramsey\Identifier\Uuid\Internal\Time;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\Version;
use Ramsey\Test\Identifier\TestCase;

use function bin2hex;
use function hex2bin;
use function sprintf;
use function str_repeat;
use function str_replace;
use function unpack;

use const INF;
use const NAN;

class TimeTest extends TestCase
{
    #[DataProvider('timeBytesForGregorianEpochProvider')]
    public function testGetTimeBytesForGregorianEpoch(DateTimeInterface $dateTime, string $expectedBytes): void
    {
        $bytes = Time::getTimeBytesForGregorianEpoch($dateTime);

        $this->assertSame(
            $expectedBytes,
            $bytes,
            sprintf('Expected "%s", received "%s"', bin2hex($expectedBytes), bin2hex($bytes)),
        );
    }

    #[DataProvider('timeBytesForGregorianEpochProvider')]
    public function testGetIntervalsSinceGregorianEpoch(DateTimeInterface $dateTime, string $expectedBytes): void
    {
        /** @var array{1: int} $expected */
        $expected = unpack('J', $expectedBytes);

        $this->assertSame($expected[1], Time::getIntervalsSinceGregorianEpoch($dateTime));
    }

    /**
     * @return list<array{dateTime: DateTimeInterface, expectedBytes: non-empty-string}>
     */
    public static function timeBytesForGregorianEpochProvider(): array
    {
        return [
            [
                'dateTime' => new DateTimeImmutable('1582-10-15 00:00:00'),
                'expectedBytes' => "\x00\x00\x00\x00\x00\x00\x00\x00",
            ],
            [
                'dateTime' => new DateTimeImmutable('1970-01-01 00:00:00'),
                'expectedBytes' => "\x01\xb2\x1d\xd2\x13\x81\x40\x00",
            ],
            [
                'dateTime' => new DateTimeImmutable('2022-09-26 17:53:42.123456'),
                'expectedBytes' => "\x01\xed\x3d\xc4\x28\x87\xed\x80",
            ],
            [
                'dateTime' => new DateTimeImmutable('5236-03-31 21:21:00.684697'),
                'expectedBytes' => "\x0f\xff\xff\xff\xff\xff\xff\xfa",
            ],
            [
                'dateTime' => new DateTimeImmutable('1582-10-15 00:00:00.000001'),
                'expectedBytes' => "\x00\x00\x00\x00\x00\x00\x00\x0a",
            ],
            [
                'dateTime' => new DateTimeImmutable('1969-12-31 23:59:59.500000'),
                'expectedBytes' => "\x01\xb2\x1d\xd2\x13\x34\xf4\xc0",
            ],
            [
                'dateTime' => new DateTimeImmutable('1969-12-31 23:59:59.999999'),
                'expectedBytes' => "\x01\xb2\x1d\xd2\x13\x81\x3f\xf6",
            ],
        ];
    }

    public function testGetTimeBytesForGregorianEpochThrowsExceptionForEarlyDate(): void
    {
        $dateTime = new DateTimeImmutable('1582-10-14 23:59:59.999999');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date is earlier than the minimum value allowed for Gregorian time UUIDs: 1582-10-14 23:59:59.999999',
        );

        Time::getTimeBytesForGregorianEpoch($dateTime);
    }

    public function testGetTimeBytesForGregorianEpochNamesTheEarlyDateWithItsOffset(): void
    {
        $dateTime = new DateTimeImmutable('1582-10-14 19:59:59.999999 -04:00');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date is earlier than the minimum value allowed for Gregorian time UUIDs: '
            . '1582-10-14 19:59:59.999999 -04:00',
        );

        Time::getTimeBytesForGregorianEpoch($dateTime);
    }

    public function testGetTimeBytesForGregorianEpochThrowsExceptionForOutOfBoundsDate(): void
    {
        $dateTime = new DateTimeImmutable('5236-03-31 21:21:00.684698');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date exceeds the maximum value allowed for Gregorian time UUIDs: 5236-03-31 21:21:00.684698',
        );

        Time::getTimeBytesForGregorianEpoch($dateTime);
    }

    public function testGetIntervalsSinceGregorianEpochThrowsExceptionForEarlyDate(): void
    {
        $dateTime = new DateTimeImmutable('1582-10-14 23:59:59.999999');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date is earlier than the minimum value allowed for Gregorian time UUIDs: 1582-10-14 23:59:59.999999',
        );

        Time::getIntervalsSinceGregorianEpoch($dateTime);
    }

    public function testGetIntervalsSinceGregorianEpochThrowsExceptionForOutOfBoundsDate(): void
    {
        $dateTime = new DateTimeImmutable('5236-03-31 21:21:00.684698');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date exceeds the maximum value allowed for Gregorian time UUIDs: 5236-03-31 21:21:00.684698',
        );

        Time::getIntervalsSinceGregorianEpoch($dateTime);
    }

    #[TestWith(['@103072857661'])]
    #[TestWith(['@1000000000000'])]
    #[TestWith(['@9223372036854775'])]
    public function testGetTimeBytesForGregorianEpochThrowsExceptionForDateFarAfterMaximum(string $dateTime): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The date exceeds the maximum value allowed for Gregorian time UUIDs');

        Time::getTimeBytesForGregorianEpoch(new DateTimeImmutable($dateTime));
    }

    #[TestWith(['@103072857661'])]
    #[TestWith(['@1000000000000'])]
    #[TestWith(['@9223372036854775'])]
    public function testGetIntervalsSinceGregorianEpochThrowsExceptionForDateFarAfterMaximum(string $dateTime): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The date exceeds the maximum value allowed for Gregorian time UUIDs');

        Time::getIntervalsSinceGregorianEpoch(new DateTimeImmutable($dateTime));
    }

    /**
     * @param non-empty-string $uuid
     */
    #[TestWith(['0548567a-833b-11ee-8000-000000000000', '2023-11-14 22:13:20.999999'])]
    #[TestWith(['1ee833b0-5485-667a-8000-000000000000', '2023-11-14 22:13:20.999999'])]
    #[TestWith(['0548567b-833b-11ee-8000-000000000000', '2023-11-14 22:13:21.000000'])]
    #[TestWith(['1ee833b0-5485-667b-8000-000000000000', '2023-11-14 22:13:21.000000'])]
    #[TestWith(['04afc004-833b-11ee-8000-000000000000', '2023-11-14 22:13:20.000000'])]
    #[TestWith(['1ee833b0-4afc-6004-8000-000000000000', '2023-11-14 22:13:20.000000'])]
    #[TestWith(['04afc005-833b-11ee-8000-000000000000', '2023-11-14 22:13:20.000001'])]
    #[TestWith(['1ee833b0-4afc-6005-8000-000000000000', '2023-11-14 22:13:20.000001'])]
    #[TestWith(['13813ffb-1dd2-11b2-8000-000000000000', '1970-01-01 00:00:00.000000'])]
    #[TestWith(['1b21dd21-3813-6ffb-8000-000000000000', '1970-01-01 00:00:00.000000'])]
    #[TestWith(['13813ffa-1dd2-11b2-8000-000000000000', '1969-12-31 23:59:59.999999'])]
    #[TestWith(['1b21dd21-3813-6ffa-8000-000000000000', '1969-12-31 23:59:59.999999'])]
    #[TestWith(['13813ff1-1dd2-11b2-8000-000000000000', '1969-12-31 23:59:59.999999'])]
    #[TestWith(['1b21dd21-3813-6ff1-8000-000000000000', '1969-12-31 23:59:59.999999'])]
    #[TestWith(['13813ff0-1dd2-11b2-8000-000000000000', '1969-12-31 23:59:59.999998'])]
    #[TestWith(['1b21dd21-3813-6ff0-8000-000000000000', '1969-12-31 23:59:59.999998'])]
    #[TestWith(['12e8a97b-1dd2-11b2-8000-000000000000', '1969-12-31 23:59:59.000000'])]
    #[TestWith(['1b21dd21-2e8a-697b-8000-000000000000', '1969-12-31 23:59:59.000000'])]
    #[TestWith(['12e8a97a-1dd2-11b2-8000-000000000000', '1969-12-31 23:59:58.999999'])]
    #[TestWith(['1b21dd21-2e8a-697a-8000-000000000000', '1969-12-31 23:59:58.999999'])]
    public function testGetDateTimeForUuidRoundsToTheNearestMicrosecond(string $uuid, string $expectedTime): void
    {
        // Each timestamp is not a whole number of microseconds. The seconds
        // are rounded down and the rest is rounded to the nearest microsecond,
        // with a half rounded up, on both sides of the Unix Epoch.
        $uuid = (new UuidFactory())->createFromString($uuid);

        $this->assertSame($expectedTime, Time::getDateTimeForUuid($uuid)->format('Y-m-d H:i:s.u'));
    }

    /**
     * @param non-empty-string $uuid
     */
    #[DataProvider('getDateTimeForUuidProvider')]
    public function testGetDateTimeForUuid(string $uuid, string $expectedTime): void
    {
        $uuid = (new UuidFactory())->createFromString($uuid);

        $this->assertSame($expectedTime, Time::getDateTimeForUuid($uuid)->format('Y-m-d H:i:s.u'));
    }

    /**
     * @return array<string, array{uuid: non-empty-string, expectedTime: string}>
     */
    public static function getDateTimeForUuidProvider(): array
    {
        return [
            'v1 UUID' => [
                'uuid' => '27433d43-011d-1a6a-8161-1550863792c9',
                'expectedTime' => '3960-10-02 03:47:43.500628',
            ],
            'v2 UUID' => [
                'uuid' => '27433d43-011d-2a6a-8101-1550863792c9',
                'expectedTime' => '3960-10-02 03:46:37.628826',
            ],
            'v6 UUID' => [
                'uuid' => 'a6a011d2-7433-6d43-8161-1550863792c9',
                'expectedTime' => '3960-10-02 03:47:43.500628',
            ],
            'v7 UUID' => [
                'uuid' => '3922e67a-910c-704c-8bd3-a5765a69f0d9',
                'expectedTime' => '3960-10-02 03:47:43.500000',
            ],
            'v1 GUID' => [
                'uuid' => '27433d43-011d-1a6a-d161-1550863792c9',
                'expectedTime' => '3960-10-02 03:47:43.500628',
            ],
            'v2 GUID' => [
                'uuid' => '27433d43-011d-2a6a-d101-1550863792c9',
                'expectedTime' => '3960-10-02 03:46:37.628826',
            ],
            'v6 GUID' => [
                'uuid' => 'a6a011d2-7433-6d43-d161-1550863792c9',
                'expectedTime' => '3960-10-02 03:47:43.500628',
            ],
            'v7 GUID' => [
                'uuid' => '3922e67a-910c-704c-bbd3-a5765a69f0d9',
                'expectedTime' => '3960-10-02 03:47:43.500000',
            ],
            'minimum UUID' => [
                'uuid' => '00000000-0000-1000-8000-000000000000',
                'expectedTime' => '1582-10-15 00:00:00.000000',
            ],
            'maximum UUID' => [
                'uuid' => 'ffffffff-ffff-1fff-8000-000000000000',
                'expectedTime' => '5236-03-31 21:21:00.684698',
            ],

            // PHP uses microsecond resolution, while UUIDs use 100-nanosecond
            // interval resolution. As a result, multiple UUIDs can have the
            // same timestamp.
            'maximum UUID timestamp resolution A' => [
                'uuid' => 'fffffffa-ffff-1fff-8000-000000000000',
                'expectedTime' => '5236-03-31 21:21:00.684697',
            ],
            'maximum UUID timestamp resolution B' => [
                'uuid' => 'fffffffb-ffff-1fff-8000-000000000000',
                'expectedTime' => '5236-03-31 21:21:00.684697',
            ],
            'maximum UUID timestamp resolution C' => [
                'uuid' => 'fffffffc-ffff-1fff-8000-000000000000',
                'expectedTime' => '5236-03-31 21:21:00.684697',
            ],
        ];
    }

    public function testGetDateTimeForUuidThrowsForAVersionWithoutATime(): void
    {
        $uuid = $this->mockery(TimeBasedUuid::class);
        $uuid->allows('toBytes')->andReturn(str_repeat("\x00", 16));
        $uuid->allows('getVersion')->andReturn(Version::Random);

        $this->expectException(BadMethodCall::class);
        $this->expectExceptionMessage('method called out of context');

        Time::getDateTimeForUuid($uuid);
    }

    #[TestWith([''])]
    #[TestWith(["\x01\x8b\xcf\xe5\x68\x00\x70\x00"])]
    #[TestWith(["\x01\x8b\xcf\xe5\x68\x00\x70\x00\x80\x00\x00\x00\x00\x00\x00"])]
    #[TestWith(["\x01\x8b\xcf\xe5\x68\x00\x70\x00\x80\x00\x00\x00\x00\x00\x00\x00\x00"])]
    public function testGetDateTimeForUuidThrowsForAUuidThatDoesNotHave16Bytes(string $bytes): void
    {
        $uuid = $this->mockery(TimeBasedUuid::class);
        $uuid->allows('toBytes')->andReturn($bytes);
        $uuid->allows('getVersion')->andReturn(Version::UnixTime);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The UUID must have 16 bytes to have a timestamp');

        Time::getDateTimeForUuid($uuid);
    }

    /**
     * @param non-empty-string $uuid
     */
    #[TestWith(['00000000-0000-7000-8000-000000000000', '1970-01-01 00:00:00.000000'])]
    #[TestWith(['00000000-0001-7000-8000-000000000000', '1970-01-01 00:00:00.001000'])]
    #[TestWith(['00000000-03e7-7000-8000-000000000000', '1970-01-01 00:00:00.999000'])]
    #[TestWith(['00000000-03e8-7000-8000-000000000000', '1970-01-01 00:00:01.000000'])]
    #[TestWith(['80000000-0000-7000-8000-000000000000', '6429-10-17 02:45:55.328000'])]
    #[TestWith(['ffffffff-ffff-7000-8000-000000000000', '10889-08-02 05:31:50.655000'])]
    #[TestWith(['ffffffff-ffff-7fff-bfff-ffffffffffff', '10889-08-02 05:31:50.655000'])]
    #[TestWith(['00000000-0000-6000-8000-000000000000', '1582-10-15 00:00:00.000000'])]
    #[TestWith(['ffffffff-ffff-6fff-8000-000000000000', '5236-03-31 21:21:00.684698'])]
    #[TestWith(['ffffffff-ffff-2fff-8000-000000000000', '5236-03-31 21:13:51.187968'])]
    #[TestWith(['00000000-ffff-2fff-8000-000000000000', '5236-03-31 21:13:51.187968'])]
    public function testGetDateTimeForUuidReadsEveryBitOfTheTimestamp(string $uuid, string $expectedTime): void
    {
        /** @var non-empty-string $bytes */
        $bytes = hex2bin(str_replace('-', '', $uuid));

        $string = (new UuidFactory())->createFromString($uuid);
        $bytes = (new UuidFactory())->createFromBytes($bytes);

        $this->assertSame($expectedTime, Time::getDateTimeForUuid($string)->format('Y-m-d H:i:s.u'));
        $this->assertSame($expectedTime, Time::getDateTimeForUuid($bytes)->format('Y-m-d H:i:s.u'));
        $this->assertSame('+00:00', Time::getDateTimeForUuid($bytes)->getTimezone()->getName());
    }

    #[TestWith([-12219292800.0, 0])]
    #[TestWith([-12219292799.999998, 20])]
    #[TestWith([-0.000001, 0x01b21dd213814000 - 10])]
    #[TestWith([0.0, 0x01b21dd213814000])]
    #[TestWith([0.0000004, 0x01b21dd213814000])]
    #[TestWith([0.0000005, 0x01b21dd213814000 + 10])]
    #[TestWith([1700000000.0, 139192928000000000])]
    #[TestWith([1700000000.123456, 139192928001234560])]
    #[TestWith([1700000000.1234562, 139192928001234560])]
    #[TestWith([1700000000.1234567, 139192928001234570])]
    #[TestWith([103072857659.0, 1152921504590000000])]
    public function testGetIntervalsForSeconds(float $seconds, int $expected): void
    {
        $this->assertSame($expected, Time::getIntervalsForSeconds($seconds));
    }

    #[TestWith([-12219292800.000001, '-12219292800.000002'])]
    #[TestWith([-12219292801.0, '-12219292801.0'])]
    #[TestWith([103072857660.0, '103072857660.0'])]
    #[TestWith([1.0e300, '1.0E+300'])]
    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    public function testGetIntervalsForSecondsThrowsForATimeOutsideTheRange(float $seconds, string $received): void
    {
        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The system must return the current time as a count of seconds from 1582-10-15 00:00:00 UTC '
            . 'to 5236-03-31 21:21:00 UTC; received ' . $received,
        );

        Time::getIntervalsForSeconds($seconds);
    }
}
