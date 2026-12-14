<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use DateTimeImmutable;
use FastUuid\Exception\UnsupportedOperationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Ulid\UlidFactory;
use Ramsey\Identifier\Uuid\UuidV7;
use Ramsey\Identifier\Uuid\UuidV7Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;
use RuntimeException;

use function abs;
use function gmdate;
use function str_repeat;
use function substr;
use function time;

class UuidV7FactoryTest extends TestCase
{
    private UuidV7Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new UuidV7Factory();
    }

    public function testCreateThrowsExceptionForTooEarlyTimestamp(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Timestamp may not be earlier than the Unix Epoch');

        $this->factory->create(new DateTimeImmutable('1969-12-31 23:59:59.999999'));
    }

    public function testCreateSetsTheVersionAndVariantOnTheTimeAndCounter(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.123456);
        ReplacedFunctions::returns('random_bytes', "\xff\xff\xff\xff\xff\xff\xff\xff");

        $uuid = $this->factory->create();

        $this->assertSame('018bcfe5-687b-774b-bfff-ffffffffffff', $uuid->toString());
        $this->assertSame('2023-11-14 22:13:20.123', $uuid->getDateTime()->format('Y-m-d H:i:s.v'));
    }

    public function testCreateWithADateTimeSetsTheVersionAndVariantOnTheTimeAndCounter(): void
    {
        ReplacedFunctions::returns('random_bytes', "\xff\xff\xff\xff\xff\xff\xff\xff");

        $uuid = $this->factory->create(new DateTimeImmutable('@1700000000.123456'));

        $this->assertSame('018bcfe5-687b-774b-bfff-ffffffffffff', $uuid->toString());
    }

    public function testCreatePassesOnTheStringOfTheExtension(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::returns('uuid_v7', '018bcfe5-687b-774b-bfff-ffffffffffff');
        ReplacedFunctions::throws('microtime', new RuntimeException('The system time was read'));

        $uuid = $this->factory->create();

        $this->assertSame('018bcfe5-687b-774b-bfff-ffffffffffff', $uuid->toString());
    }

    public function testCreateMakesTheUuidItselfWhenTheExtensionThrows(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::throws('uuid_v7', new RandomException('The extension failed'));
        ReplacedFunctions::throws('fast_uuid_random_bytes', new RandomException('The extension failed'));
        ReplacedFunctions::returns('microtime', 1700000000.123456);
        ReplacedFunctions::returns('random_bytes', "\xff\xff\xff\xff\xff\xff\xff\xff");

        $this->assertSame('018bcfe5-687b-774b-bfff-ffffffffffff', $this->factory->create()->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateMakesTheUuidItselfWhenTheExtensionThrowsItsOwnException(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::throws('uuid_v7', new UnsupportedOperationException('The extension failed'));
        ReplacedFunctions::throws('fast_uuid_random_bytes', new UnsupportedOperationException('The extension failed'));
        ReplacedFunctions::returns('microtime', 1700000000.123456);
        ReplacedFunctions::returns('random_bytes', "\xff\xff\xff\xff\xff\xff\xff\xff");

        $this->assertSame('018bcfe5-687b-774b-bfff-ffffffffffff', $this->factory->create()->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateWithTheLoadedExtension(): void
    {
        $this->useFastUuid();

        $other = new UuidV7Factory();
        $before = time();
        $first = $this->factory->create();
        $previous = $first;

        $this->assertTrue((new UuidV7($first->toString()))->equals($first));
        $this->assertLessThanOrEqual(1, abs((int) $first->getDateTime()->format('U') - $before));

        for ($i = 0; $i < 1000; $i++) {
            $uuid = ($i % 2 === 0 ? $other : $this->factory)->create();

            $this->assertGreaterThan(0, $uuid->compareTo($previous));
            $previous = $uuid;
        }
    }

    public function testCreateForADateTimeDoesNotAskTheExtension(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::throws('uuid_v7', new RuntimeException('The extension was reached'));
        ReplacedFunctions::throws('fast_uuid_random_bytes', new RandomException('The extension failed'));
        ReplacedFunctions::returns('random_bytes', "\xff\xff\xff\xff\xff\xff\xff\xff");

        $dateTime = new DateTimeImmutable('@1700000000.123456');

        $this->assertSame('018bcfe5-687b-774b-bfff-ffffffffffff', $this->factory->create($dateTime)->toString());

        $this->resetSharedState();

        $uuid = (new UuidV7Factory())->createFromDateTime($dateTime);

        $this->assertSame('018bcfe5-687b-774b-bfff-ffffffffffff', $uuid->toString());
    }

    public function testCreateReturnsAUuidTheConstructorAccepts(): void
    {
        $uuids = [
            $this->factory->create(),
            $this->factory->create(new DateTimeImmutable('2022-09-25 17:32:12.294208')),
        ];

        foreach ($uuids as $uuid) {
            $copy = new UuidV7($uuid->toString());

            $this->assertTrue($copy->equals($uuid));
            $this->assertSame($uuid->toBytes(), $copy->toBytes());
        }
    }

    public function testCreateFormatsTheLargestTimestampAndCounter(): void
    {
        ReplacedFunctions::replace('random_bytes', static fn (int $length): string => str_repeat("\xff", $length));

        $dateTime = new DateTimeImmutable('@281474976710.655999');

        // The first UUID for this date-time has the fraction 4091. Each later
        // UUID for the same date-time overflows the counter, so the fraction
        // moves up by one. The fifth UUID has the largest fraction, 4095.
        for ($i = 0; $i < 5; $i++) {
            $uuid = $this->factory->create($dateTime);
        }

        $this->assertSame('ffffffff-ffff-7fff-bfff-ffffffffffff', $uuid->toString());
        $this->assertSame("\xff\xff\xff\xff\xff\xff\x7f\xff\xbf\xff\xff\xff\xff\xff\xff\xff", $uuid->toBytes());
    }

    public function testCreateThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('No random bytes');
        ReplacedFunctions::throws('random_bytes', $failure);

        try {
            $this->factory->create();
            $this->fail('The factory created a UUID without random bytes');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testCreateThrowsWhenTheSystemTimeIsBeforeTheUnixEpoch(): void
    {
        ReplacedFunctions::returns('microtime', -1.0);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is before 1970-01-01 00:00:00.000 UTC, the first time the factory can use',
        );

        $this->factory->create();
    }

    public function testCreateWithDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12');
        $uuid = $this->factory->create(dateTime: $dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());
        $this->assertSame('2022-09-25T17:32:12+00:00', $uuid->getDateTime()->format('c'));
        $this->assertSame('018375b4-e160', substr($uuid->toString(), 0, 13));
    }

    public function testCreateFromBytes(): void
    {
        $uuid = $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x7f\xff\x8f\xff\xff\xff\xff\xff\xff\xff");

        $this->assertSame('ffffffff-ffff-7fff-8fff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromBytesThrowsException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-byte octet string');

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x7f\xff\x8f\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromBytesThrowsExceptionForNonVersion7Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Invalid version 7 UUID: "\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"',
        );

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\xff\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.294208');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());
        $this->assertSame('2022-09-25 17:32:12.294000', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('018375b4-e286', substr($uuid->toString(), 0, 13));
    }

    public function testCreateFromMaximumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('@281474976710.655000');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());

        $this->assertSame('10889-08-02 05:31:50.655000', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('ffffffff-ffff', substr($uuid->toString(), 0, 13));
    }

    public function testCreateFromMinimumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('1970-01-01 00:00:00.000000');
        $uuid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $uuid->getDateTime());

        // We lose up to 7+ minutes of time with UUID version 2.
        $this->assertSame('1970-01-01 00:00:00.000000', $uuid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('00000000-0000', substr($uuid->toString(), 0, 13));
    }

    public function testCreateFromDateTimeThrowsExceptionForTooEarlyDate(): void
    {
        $dateTime = new DateTimeImmutable('1969-12-31 23:59:59.999999');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Timestamp may not be earlier than the Unix Epoch');

        $this->factory->createFromDateTime($dateTime);
    }

    public function testCreateFromDateTimeThrowsExceptionForTooLateDate(): void
    {
        $dateTime = new DateTimeImmutable('@281474976710.656000');

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date exceeds the maximum value allowed for Unix Epoch time UUIDs: 10889-08-02 05:31:50.656000 +00:00',
        );

        $this->factory->createFromDateTime($dateTime);
    }

    public function testCreateFromIntegerWithMaxInteger(): void
    {
        $uuid = $this->factory->createFromInteger('340282366920937858995853114098753470463');

        $this->assertSame('ffffffff-ffff-7fff-bfff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromIntegerWithMinInteger(): void
    {
        $uuid = $this->factory->createFromInteger('528914269453437118709760');

        $this->assertSame('00000000-0000-7000-8000-000000000000', $uuid->toString());
    }

    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid integer: "foobar"');

        /** @phpstan-ignore-next-line */
        $this->factory->createFromInteger('foobar');
    }

    public function testCreateFromIntegerThrowsExceptionForNonVersion7Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid version 7 UUID: 0');

        $this->factory->createFromInteger(0);
    }

    public function testCreateFromString(): void
    {
        $uuid = $this->factory->createFromString('ffffffff-ffff-7fff-8fff-ffffffffffff');

        $this->assertSame('ffffffff-ffff-7fff-8fff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromStringThrowsExceptionForWrongLength(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffffffff-ffff-7fff-8fff-fffffffffffff');
    }

    public function testCreateFromStringThrowsExceptionForWrongFormat(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffff-ffffffff-7fff-8fff-ffffffffffff');
    }

    public function testCreateEachUuidIsMonotonicallyIncreasing(): void
    {
        $previous = $this->factory->create();

        // Create a bunch of UUIDs and assert that each one is greater than the
        // last.
        for ($i = 0; $i < 40_000; $i++) {
            // Capture the time before and after creating the UUID, in case this
            // test rolls over from one minute to the next.
            $before = gmdate('Y-m-d H:i');
            $uuid = $this->factory->create();
            $after = gmdate('Y-m-d H:i');
            $this->assertContains($uuid->getDateTime()->format('Y-m-d H:i'), [$before, $after]);
            $this->assertGreaterThan(0, $uuid->compareTo($previous));
            $previous = $uuid;
        }
    }

    public function testCreateEachUuidFromSameDateTimeIsMonotonicallyIncreasing(): void
    {
        $dateTime = new DateTimeImmutable();

        $previous = $this->factory->create($dateTime);

        // Create a bunch of UUIDs and assert that each one is greater than the
        // last.
        for ($i = 0; $i < 40_000; $i++) {
            $uuid = $this->factory->create($dateTime);
            $this->assertGreaterThan(0, $uuid->compareTo($previous));
            $this->assertSame($dateTime->format('Y-m-d H:i'), $uuid->getDateTime()->format('Y-m-d H:i'));
            $previous = $uuid;
        }
    }

    public function testCreateAfterAFutureDateTimeReturnsTheCurrentTime(): void
    {
        $this->factory->create(new DateTimeImmutable('2100-01-01 00:00:00 +00:00'));

        $before = gmdate('Y-m-d H:i');
        $uuid = $this->factory->create();
        $ulid = (new UlidFactory())->create();
        $after = gmdate('Y-m-d H:i');

        $this->assertContains($uuid->getDateTime()->format('Y-m-d H:i'), [$before, $after]);
        $this->assertContains($ulid->getDateTime()->format('Y-m-d H:i'), [$before, $after]);
    }

    public function testCreateFromHexadecimal(): void
    {
        $uuid = $this->factory->createFromHexadecimal('017f22e279b07cc398c4dc0c0c07398f');

        $this->assertSame('017f22e2-79b0-7cc3-98c4-dc0c0c07398f', $uuid->toString());
    }

    #[DataProvider('createFromHexadecimalThrowsExceptionProvider')]
    public function testCreateFromHexadecimalThrowsExceptionForInvalidHexadecimal(string $hexadecimal): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 32-character hexadecimal string');

        $this->factory->createFromHexadecimal($hexadecimal);
    }

    /**
     * @return array<string, array{hexadecimal: string}>
     */
    public static function createFromHexadecimalThrowsExceptionProvider(): array
    {
        return [
            'too short' => ['hexadecimal' => '017f22e279b07cc398c4dc0c0c07398'],
            'too long' => ['hexadecimal' => '017f22e279b07cc398c4dc0c0c07398fa'],
            'not hexadecimal' => ['hexadecimal' => '017f22e279b07cc398c4dc0c0c07398g'],
        ];
    }
}
