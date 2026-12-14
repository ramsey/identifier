<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use FastUuid\Exception\UnsupportedOperationException;
use FastUuid\Uuid as FastUuid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\BadMethodCall;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\TimeBasedUuid;
use Ramsey\Identifier\Uuid\Internal\Time;
use Ramsey\Identifier\Uuid\MicrosoftGuid;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\UuidV1;
use Ramsey\Identifier\Uuid\UuidV2;
use Ramsey\Identifier\Uuid\UuidV6;
use Ramsey\Identifier\Uuid\UuidV7;
use Ramsey\Identifier\Uuid\Version;
use Ramsey\Test\Identifier\TestCase;

use function bin2hex;
use function class_alias;
use function extension_loaded;
use function hex2bin;
use function sprintf;
use function str_repeat;
use function str_replace;
use function unpack;

use const INF;
use const NAN;

class TimeTest extends TestCase
{
    private const string GUID_STRING = '04afc000-833b-11ee-8005-010000000001';
    private const string GUID_NETWORK_BYTES = "\x04\xaf\xc0\x00\x83\x3b\x11\xee\x80\x05\x01\x00\x00\x00\x00\x01";
    private const string MICROSOFT_GUID_STRING = '04afc000-833b-11ee-c005-010000000001';
    private const string MICROSOFT_GUID_NETWORK_BYTES
        = "\x04\xaf\xc0\x00\x83\x3b\x11\xee\xc0\x05\x01\x00\x00\x00\x00\x01";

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

    /**
     * @param class-string<UuidV1 | UuidV2 | UuidV6 | UuidV7> $class
     * @param non-empty-string $uuid
     */
    #[RequiresPhpExtension('fast_uuid')]
    #[DataProvider('dateTimesOfTheExtensionProvider')]
    public function testGetDateTimeWithTheLoadedExtension(string $class, string $uuid, string $expected): void
    {
        $expectedDescription = [DateTimeImmutable::class, '+00:00', $expected];

        $this->assertSame($expectedDescription, $this->describe((new $class($uuid))->getDateTime()));

        $this->useFastUuid();

        $this->assertSame($expectedDescription, $this->describe((new $class($uuid))->getDateTime()));
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testGetDateTimeOfAGuidWithTheLoadedExtension(): void
    {
        // The extension gives the same date-time as this library for a GUID of
        // the RFC 9562 variant, and it refuses a GUID of the Microsoft variant.
        // No value makes its date-time differ, so the tests with a replaced
        // FastUuid\Uuid show that these are not sent to it.
        $expected = [DateTimeImmutable::class, '+00:00', '2023-11-14 22:13:20.000000 +00:00'];

        $this->assertSame([$expected, $expected], $this->describeGuids());
        $this->assertSame($expected, $this->describe(FastUuid::fromBytes(self::GUID_NETWORK_BYTES)->getDateTime()));

        $refused = false;

        try {
            FastUuid::fromBytes(self::MICROSOFT_GUID_NETWORK_BYTES)->getDateTime();
        } catch (UnsupportedOperationException) {
            $refused = true;
        }

        $this->assertTrue($refused, 'The extension read a timestamp of a UUID of the Microsoft variant');

        $this->useFastUuid();

        $this->assertSame([$expected, $expected], $this->describeGuids());
    }

    #[RunInSeparateProcess]
    public function testGetDateTimeAsksTheExtensionForVersions1And2And6And7(): void
    {
        $this->replaceFastUuid();

        foreach (self::dateTimesOfTheExtensionProvider() as $name => [$class, $string]) {
            /** @var non-empty-string $bytes */
            $bytes = (string) hex2bin(str_replace('-', '', $string));

            FastUuidDouble::$received = [];

            $dateTime = (new $class($bytes))->getDateTime();

            $this->assertSame(FastUuidDouble::DATE_TIME, $dateTime->format('Y-m-d H:i:s.u P'), $name);
            $this->assertSame([$bytes], FastUuidDouble::$received, $name);
        }
    }

    #[RunInSeparateProcess]
    public function testGetDateTimeDoesNotAskTheExtensionForAGuid(): void
    {
        $this->replaceFastUuid();

        $expected = [DateTimeImmutable::class, '+00:00', '2023-11-14 22:13:20.000000 +00:00'];

        $this->assertSame([$expected, $expected], $this->describeGuids());
        $this->assertSame([], FastUuidDouble::$received);
    }

    /**
     * @return array<string, array{class-string<UuidV1 | UuidV2 | UuidV6 | UuidV7>, non-empty-string, string}>
     */
    public static function dateTimesOfTheExtensionProvider(): array
    {
        return [
            'version 1 at the first timestamp' => [
                UuidV1::class,
                '00000000-0000-1000-8000-010000000000',
                '1582-10-15 00:00:00.000000 +00:00',
            ],
            'version 1 at the last timestamp' => [
                UuidV1::class,
                'ffffffff-ffff-1fff-8000-010000000000',
                '5236-03-31 21:21:00.684698 +00:00',
            ],
            'version 1 at 2026-12-13 12:00:00.123456' => [
                UuidV1::class,
                'b8f8f680-f6ec-11f1-8005-010000000001',
                '2026-12-13 12:00:00.123456 +00:00',
            ],
            'version 1 with a last digit of 5' => [
                UuidV1::class,
                '00000005-0000-1000-8000-010000000000',
                '1582-10-15 00:00:00.000001 +00:00',
            ],
            'version 2 at the first timestamp' => [
                UuidV2::class,
                '00000000-0000-2000-8000-010000000000',
                '1582-10-15 00:00:00.000000 +00:00',
            ],
            'version 2 at the last timestamp' => [
                UuidV2::class,
                '00000000-ffff-2fff-8000-010000000000',
                '5236-03-31 21:13:51.187968 +00:00',
            ],
            'version 2 at 2023-11-14 22:13:12.137318' => [
                UuidV2::class,
                '000003e8-833b-21ee-8501-010000000001',
                '2023-11-14 22:13:12.137318 +00:00',
            ],
            'version 2 with the largest local identifier' => [
                UuidV2::class,
                'ffffffff-833b-21ee-8501-010000000001',
                '2023-11-14 22:13:12.137318 +00:00',
            ],
            'version 6 at the first timestamp' => [
                UuidV6::class,
                '00000000-0000-6000-8000-010000000000',
                '1582-10-15 00:00:00.000000 +00:00',
            ],
            'version 6 at the last timestamp' => [
                UuidV6::class,
                'ffffffff-ffff-6fff-8000-010000000000',
                '5236-03-31 21:21:00.684698 +00:00',
            ],
            'version 6 at 2026-12-13 12:00:00.123456' => [
                UuidV6::class,
                '1f1f6ecb-8f8f-6680-8005-010000000001',
                '2026-12-13 12:00:00.123456 +00:00',
            ],
            'version 6 with a last digit of 5' => [
                UuidV6::class,
                '00000000-0000-6005-8000-010000000000',
                '1582-10-15 00:00:00.000001 +00:00',
            ],
            'version 7 at the first timestamp' => [
                UuidV7::class,
                '00000000-0000-7000-8000-000000000000',
                '1970-01-01 00:00:00.000000 +00:00',
            ],
            'version 7 at the last timestamp' => [
                UuidV7::class,
                'ffffffff-ffff-7fff-8000-000000000000',
                '10889-08-02 05:31:50.655000 +00:00',
            ],
            'version 7 at 2026-12-13 12:00:00.123' => [
                UuidV7::class,
                '01a26f46-2e7b-7000-8000-000000000000',
                '2026-12-13 12:00:00.123000 +00:00',
            ],
        ];
    }

    /**
     * Puts FastUuidDouble in the place of FastUuid\Uuid, in a test that runs
     * in its own process on a PHP without the extension, and makes this
     * library act as if the extension is loaded
     */
    private function replaceFastUuid(): void
    {
        if (extension_loaded('fast_uuid')) {
            $this->markTestSkipped('FastUuid\Uuid cannot be replaced where the extension is loaded');
        }

        class_alias(FastUuidDouble::class, FastUuid::class);

        $this->pretendFastUuid();
    }

    /**
     * @return array{class-string, string, string}
     */
    private function describe(DateTimeInterface $dateTime): array
    {
        return [$dateTime::class, $dateTime->getTimezone()->getName(), $dateTime->format('Y-m-d H:i:s.u P')];
    }

    /**
     * @return list<array{class-string, string, string}>
     */
    private function describeGuids(): array
    {
        return [
            $this->describe((new MicrosoftGuid(self::GUID_STRING))->getDateTime()),
            $this->describe((new MicrosoftGuid(self::MICROSOFT_GUID_STRING))->getDateTime()),
        ];
    }
}
