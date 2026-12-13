<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Ulid;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Ulid\MaxUlid;
use Ramsey\Identifier\Ulid\NilUlid;
use Ramsey\Identifier\Ulid\Ulid;
use Ramsey\Identifier\Ulid\UlidFactory;
use Ramsey\Identifier\Uuid\MicrosoftGuid;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\UuidV7Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function gmdate;
use function serialize;
use function sprintf;
use function str_repeat;
use function substr;
use function unserialize;

use const PHP_INT_MAX;

class UlidFactoryTest extends TestCase
{
    private UlidFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new UlidFactory();
    }

    public function testCreateReturnsTheTimeAndCounterAsTheyAre(): void
    {
        ReplacedFunctions::returns('microtime', 1700000000.123456);
        ReplacedFunctions::returns('random_bytes', "\xff\xff\xff\xff\xff\xff\xff\xff");

        $ulid = $this->factory->create();

        $this->assertSame('018bcfe5687b074b3fffffffffffffff', $ulid->toHexadecimal());
        $this->assertSame('2023-11-14 22:13:20.123', $ulid->getDateTime()->format('Y-m-d H:i:s.v'));
    }

    public function testCreateFromDateTimeReturnsTheTimeAndCounterAsTheyAre(): void
    {
        ReplacedFunctions::returns('random_bytes', "\xff\xff\xff\xff\xff\xff\xff\xff");

        $ulid = $this->factory->createFromDateTime(new DateTimeImmutable('@1700000000.123456'));

        $this->assertSame('018bcfe5687b074b3fffffffffffffff', $ulid->toHexadecimal());
    }

    public function testCreateReturnsAUlidTheConstructorAccepts(): void
    {
        $ulid = $this->factory->create();
        $fromString = new Ulid($ulid->toString());

        $this->assertTrue($fromString->equals($ulid));
        $this->assertSame($ulid->toBytes(), $fromString->toBytes());
    }

    public function testCreateFromDateTimeReturnsAUlidTheConstructorAccepts(): void
    {
        $ulid = $this->factory->createFromDateTime(new DateTimeImmutable('@1700000000.123456'));
        $fromString = new Ulid($ulid->toString());

        $this->assertTrue($fromString->equals($ulid));
        $this->assertSame($ulid->toBytes(), $fromString->toBytes());
    }

    public function testAFactoryThatHasCreatedAUlidMayBeSerialized(): void
    {
        $dateTime = new DateTimeImmutable('@1700000000.123456');
        $this->factory->create();

        $unserialized = unserialize(serialize($this->factory));

        $this->assertInstanceOf(UlidFactory::class, $unserialized);
        $this->assertStringStartsWith('01HF7YAT3V', $unserialized->createFromDateTime($dateTime)->toString());
    }

    public function testCreateThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('No random bytes');
        ReplacedFunctions::throws('random_bytes', $failure);

        try {
            $this->factory->create();
            $this->fail('The factory created a ULID without random bytes');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testCreateThrowsWhenTheSystemTimeIsAfterTheLastMillisecond(): void
    {
        ReplacedFunctions::returns('microtime', 281474976711.0);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is after 10889-08-02 05:31:50.655 UTC, the last time the factory can use',
        );

        $this->factory->create();
    }

    public function testCreateWithDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12');
        $ulid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $ulid->getDateTime());
        $this->assertSame('2022-09-25T17:32:12+00:00', $ulid->getDateTime()->format('c'));
        $this->assertSame('01GDTV9RB0', substr($ulid->toString(), 0, 10));
    }

    public function testCreateFromBytes(): void
    {
        $ulid = $this->factory->createFromBytes("\x01\x83\x95\xab\x83\x9a\xdf\x27\x40\x8c\x40\x86\xcc\x5b\x66\xf5");

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame('01GEATQ0WTVWKM1320GV65PSQN', $ulid->toString());
    }

    public function testCreateFromBytesReturnsMax(): void
    {
        $ulid = $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff");

        $this->assertInstanceOf(MaxUlid::class, $ulid);
        $this->assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', $ulid->toString());
    }

    public function testCreateFromBytesReturnsNil(): void
    {
        $ulid = $this->factory->createFromBytes("\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00");

        $this->assertInstanceOf(NilUlid::class, $ulid);
        $this->assertSame('00000000000000000000000000', $ulid->toString());
    }

    public function testCreateFromBytesThrowsException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-byte octet string');

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromHexadecimal(): void
    {
        $ulid = $this->factory->createFromHexadecimal('018395ab839adf27408c4086cc5b66f5');

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame('01GEATQ0WTVWKM1320GV65PSQN', $ulid->toString());
    }

    public function testCreateFromHexidecimalReturnsMax(): void
    {
        $ulid = $this->factory->createFromHexadecimal('ffffffffffffffffffffffffffffffff');

        $this->assertInstanceOf(MaxUlid::class, $ulid);
        $this->assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', $ulid->toString());
    }

    public function testCreateFromHexadecimalReturnsMaxForUppercase(): void
    {
        $ulid = $this->factory->createFromHexadecimal('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFF');

        $this->assertInstanceOf(MaxUlid::class, $ulid);
        $this->assertSame('ffffffffffffffffffffffffffffffff', $ulid->toHexadecimal());
    }

    public function testCreateFromHexadecimalReturnsNil(): void
    {
        $ulid = $this->factory->createFromHexadecimal('00000000000000000000000000000000');

        $this->assertInstanceOf(NilUlid::class, $ulid);
        $this->assertSame('00000000000000000000000000', $ulid->toString());
    }

    public function testCreateFromHexadecimalThrowsExceptionForWrongLength(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 32-character hexadecimal string');

        $this->factory->createFromHexadecimal('fffffffffffffffffffffffffffffffff');
    }

    public function testCreateFromHexadecimalThrowsExceptionForNonHexadecimal(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 32-character hexadecimal string');

        $this->factory->createFromHexadecimal('fffffffffffffffffffffffffffffffg');
    }

    public function testCreateFromIntegerThrowsExceptionForOutOfBoundsInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid ULID: 340282366920938463463374607431768211456');

        $this->factory->createFromInteger('340282366920938463463374607431768211456');
    }

    public function testCreateFromIntegerKeepsTheReasonAnIntegerIsOutOfBounds(): void
    {
        try {
            $this->factory->createFromInteger('340282366920938463463374607431768211456');
            $this->fail('Expected an exception');
        } catch (InvalidArgument $exception) {
            $this->assertSame(
                'The integer must not be greater than 340282366920938463463374607431768211455; '
                . 'received 340282366920938463463374607431768211456',
                $exception->getPrevious()?->getMessage(),
            );
        }
    }

    /**
     * @param numeric-string $integer
     */
    #[DataProvider('integersOfManyDigitsProvider')]
    public function testCreateFromIntegerThrowsExceptionForAnIntegerOfManyDigits(string $integer): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid ULID: ' . $integer);

        $this->factory->createFromInteger($integer);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function integersOfManyDigitsProvider(): array
    {
        return [
            '40 digits' => ['1' . str_repeat('0', 39)],
            '1,000 digits' => ['1' . str_repeat('0', 999)],
            '1,000 digits, all 9' => [str_repeat('9', 1000)],
        ];
    }

    public function testCreateFromIntegerReturnsMaxForTheLargestInteger(): void
    {
        $ulid = $this->factory->createFromInteger('340282366920938463463374607431768211455');

        $this->assertInstanceOf(MaxUlid::class, $ulid);
        $this->assertSame('340282366920938463463374607431768211455', $ulid->toInteger());
    }

    public function testCreateFromIntegerThrowsExceptionForNegativeNativeInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Unable to create a ULID from a negative integer');

        $this->factory->createFromInteger(-1);
    }

    #[DataProvider('createFromIntegerNegativeStringProvider')]
    public function testCreateFromIntegerThrowsExceptionForNegativeStringInteger(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Unable to create a ULID from a negative integer');

        /** @phpstan-ignore argument.type */
        $this->factory->createFromInteger($input);
    }

    /**
     * @return list<array{input: string}>
     */
    public static function createFromIntegerNegativeStringProvider(): array
    {
        return [
            ['input' => '-1'],
            ['input' => '-9223372036854775809'],
            ['input' => '-340282366920938463463374607431768211456'],
        ];
    }

    #[DataProvider('createFromIntegerInvalidIntegerProvider')]
    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(int | string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid integer: "%s"', ReadableValue::ofString((string) $input)));

        /** @phpstan-ignore-next-line */
        $this->factory->createFromInteger($input);
    }

    /**
     * @return list<array{input: int | string}>
     */
    public static function createFromIntegerInvalidIntegerProvider(): array
    {
        return [
            ['input' => "\0\0\0\0\0\0\x10\0\xa0\0\0\0\0\0\0\0"],
            ['input' => '00000000-0000-1000-a000-000000000000'],
            ['input' => '0000000000001000a000000000000000'],
            ['input' => '123.456'],
            ['input' => ''],
            ['input' => '+1'],
            ['input' => '-0'],
            ['input' => '-01'],
            ['input' => '-1.0'],
            ['input' => '00'],
            ['input' => '0123'],
            ['input' => '1.0'],
            ['input' => '1e3'],
            ['input' => ' 1'],
            ['input' => '1 '],
            ['input' => 'foobar'],
        ];
    }

    /**
     * @param int<0, max> | numeric-string $value
     */
    #[DataProvider('createFromIntegerNearLargestNativeIntegerProvider')]
    public function testCreateFromIntegerNearLargestNativeInteger(
        int | string $value,
        int | string $expected,
        string $expectedHexadecimal,
    ): void {
        $identifier = $this->factory->createFromInteger($value);

        $this->assertSame($expected, $identifier->toInteger());
        $this->assertSame($expectedHexadecimal, $identifier->toHexadecimal());
    }

    /**
     * @return list<array{value: int | numeric-string, expected: int | string, expectedHexadecimal: string}>
     */
    public static function createFromIntegerNearLargestNativeIntegerProvider(): array
    {
        return [
            [
                'value' => PHP_INT_MAX,
                'expected' => PHP_INT_MAX,
                'expectedHexadecimal' => '00000000000000007fffffffffffffff',
            ],
            [
                'value' => '9223372036854775806',
                'expected' => 9223372036854775806,
                'expectedHexadecimal' => '00000000000000007ffffffffffffffe',
            ],
            [
                'value' => '9223372036854775807',
                'expected' => PHP_INT_MAX,
                'expectedHexadecimal' => '00000000000000007fffffffffffffff',
            ],
            [
                'value' => '9223372036854775808',
                'expected' => '9223372036854775808',
                'expectedHexadecimal' => '00000000000000008000000000000000',
            ],
            [
                'value' => '9223372036854775809',
                'expected' => '9223372036854775809',
                'expectedHexadecimal' => '00000000000000008000000000000001',
            ],
            [
                'value' => '9223372036854776832',
                'expected' => '9223372036854776832',
                'expectedHexadecimal' => '00000000000000008000000000000400',
            ],
            [
                'value' => '18446744073709551616',
                'expected' => '18446744073709551616',
                'expectedHexadecimal' => '00000000000000010000000000000000',
            ],
        ];
    }

    /**
     * @param int | numeric-string $value
     * @param class-string $expectedType
     */
    #[DataProvider('createFromIntegerProvider')]
    public function testCreateFromInteger(int | string $value, string $expectedType): void
    {
        $ulid = $this->factory->createFromInteger($value);

        $this->assertInstanceOf($expectedType, $ulid);
    }

    /**
     * @return list<array{value: int | numeric-string, expectedType: class-string}>
     */
    public static function createFromIntegerProvider(): array
    {
        return [
            [
                'value' => '340282366920937934553716840013076889599',
                'expectedType' => Ulid::class,
            ],
            [
                'value' => '0',
                'expectedType' => NilUlid::class,
            ],
            [
                'value' => 0,
                'expectedType' => NilUlid::class,
            ],
            [
                'value' => '340282366920938463463374607431768211455',
                'expectedType' => MaxUlid::class,
            ],
            [
                'value' => PHP_INT_MAX,
                'expectedType' => Ulid::class,
            ],
            [
                'value' => (string) PHP_INT_MAX,
                'expectedType' => Ulid::class,
            ],
        ];
    }

    public function testCreateFromString(): void
    {
        $ulid = $this->factory->createFromString('01bx5zzkbkactav9wevgemmvrz');

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame('01BX5ZZKBKACTAV9WEVGEMMVRZ', $ulid->toString());
    }

    public function testCreateFromStringWithExcludedSymbols(): void
    {
        $ulid = $this->factory->createFromString('7Z1ZIZiZLZlZ0ZOZoZZZZZZZZZ');

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame('7Z1Z1Z1Z1Z1Z0Z0Z0ZZZZZZZZZ', $ulid->toString());
    }

    public function testCreateFromStringReturnsMaxUlid(): void
    {
        $ulid = $this->factory->createFromString('7ZZZZZZZZZZZZZZZZZZZZZZZZZ');

        $this->assertInstanceOf(MaxUlid::class, $ulid);
        $this->assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', $ulid->toString());
    }

    public function testCreateFromStringReturnsNilUlid(): void
    {
        $ulid = $this->factory->createFromString('00000000000000000000000000');

        $this->assertInstanceOf(NilUlid::class, $ulid);
        $this->assertSame('00000000000000000000000000', $ulid->toString());
    }

    /**
     * @param non-empty-string $value
     */
    #[TestWith(['OOOOOOOOOOOOOOOOOOOOOOOOOO'])]
    #[TestWith(['oooooooooooooooooooooooooo'])]
    #[TestWith(['0Oo0Oo0Oo0Oo0Oo0Oo0Oo0Oo0O'])]
    public function testCreateFromStringReturnsNilUlidForTheLetterO(string $value): void
    {
        $ulid = $this->factory->createFromString($value);

        $this->assertInstanceOf(NilUlid::class, $ulid);
        $this->assertSame('00000000000000000000000000', $ulid->toString());
    }

    public function testCreateFromStringReturnsMaxUlidForLowercase(): void
    {
        $ulid = $this->factory->createFromString('7zzzzzzzzzzzzzzzzzzzzzzzzz');

        $this->assertInstanceOf(MaxUlid::class, $ulid);
        $this->assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', $ulid->toString());
    }

    /**
     * @param non-empty-string $value
     */
    #[TestWith(["0000000000000000000000000\n"])]
    #[TestWith(["7ZZZZZZZZZZZZZZZZZZZZZZZZ\n"])]
    #[TestWith(["01FWHE4YDGFK1SHH6W1G60EEC\n"])]
    #[TestWith(["01FWHE4YDGFK1SHH6W1G60EE\u{e9}"])]
    #[TestWith([' 1FWHE4YDGFK1SHH6W1G60EECF'])]
    #[TestWith(['01FWHE4YDGFK1SHH6W1G60EECU'])]
    #[TestWith(['81FWHE4YDGFK1SHH6W1G60EECF'])]
    public function testCreateFromStringThrowsExceptionForAStringOfTheRightLength(string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a valid ULID string representation');

        $this->factory->createFromString($value);
    }

    /**
     * @param non-empty-string $value
     */
    #[TestWith(["0000000000000000000000000000000\n"])]
    #[TestWith(["fffffffffffffffffffffffffffffff\n"])]
    #[TestWith(["017f22e279b07cc398c4dc0c0c0739\u{e9}"])]
    #[TestWith(['+17f22e279b07cc398c4dc0c0c07398f'])]
    public function testCreateFromHexadecimalThrowsExceptionForAStringOfTheRightLength(string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 32-character hexadecimal string');

        $this->factory->createFromHexadecimal($value);
    }

    public function testCreateFromStringThrowsExceptionForWrongLength(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a valid ULID string representation');

        $this->factory->createFromString('01BX5ZZKBKACTAV9WEVGEMMVR');
    }

    public function testCreateFromStringThrowsExceptionForWrongFormat(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a valid ULID string representation');

        $this->factory->createFromString('ffffffff-ffff-7fff-8fff-fffffffffffff');
    }

    public function testCreateAfterAFutureDateTimeReturnsTheCurrentTime(): void
    {
        $this->factory->createFromDateTime(new DateTimeImmutable('2100-01-01 00:00:00 +00:00'));

        $before = gmdate('Y-m-d H:i');
        $ulid = $this->factory->create();
        $uuid = (new UuidV7Factory())->create();
        $after = gmdate('Y-m-d H:i');

        $this->assertContains($ulid->getDateTime()->format('Y-m-d H:i'), [$before, $after]);
        $this->assertContains($uuid->getDateTime()->format('Y-m-d H:i'), [$before, $after]);
    }

    public function testCreatedUlidConvertsToTheVersion7UuidWithTheSameTimeAndCounter(): void
    {
        // The version is in the first four bits of the seventh byte, and the
        // variant is in the first two bits of the ninth.
        $versionAndVariant = "\x00\x00\x00\x00\x00\x00\x70\x00\x80\x00\x00\x00\x00\x00\x00\x00";
        $fromDateTime = new DateTimeImmutable('2023-11-14 22:13:20.999999 +00:00');

        for ($i = 0; $i < 1000; $i++) {
            foreach ([$this->factory->create(), $this->factory->createFromDateTime($fromDateTime)] as $ulid) {
                $this->assertSame("\x00", $ulid->toBytes()[6] & "\xf0");
                $this->assertSame("\x00", $ulid->toBytes()[8] & "\xc0");
                $this->assertSame($ulid->toBytes() | $versionAndVariant, $ulid->toUuidV7()->toBytes());
            }
        }
    }

    public function testCreateEachUlidIsMonotonicallyIncreasing(): void
    {
        $previous = $this->factory->create();

        // Create a ton of ULIDs and assert that each one is greater than the
        // last.
        for ($i = 0; $i < 40_000; $i++) {
            // Capture the time before and after creating the ULID, in case this
            // test rolls over from one minute to the next.
            $before = gmdate('Y-m-d H:i');
            $ulid = $this->factory->create();
            $after = gmdate('Y-m-d H:i');
            $this->assertContains($ulid->getDateTime()->format('Y-m-d H:i'), [$before, $after]);
            $this->assertTrue($ulid->compareTo($previous) > 0);
            $previous = $ulid;
        }
    }

    public function testCreateEachUlidFromSameDateTimeIsMonotonicallyIncreasing(): void
    {
        $dateTime = new DateTimeImmutable();

        $previous = $this->factory->createFromDateTime($dateTime);

        // Create a ton of ULIDs and assert that each one is greater than the
        // last.
        for ($i = 0; $i < 40_000; $i++) {
            $ulid = $this->factory->createFromDateTime($dateTime);
            $this->assertTrue($ulid->compareTo($previous) > 0);
            $this->assertSame($dateTime->format('Y-m-d H:i'), $ulid->getDateTime()->format('Y-m-d H:i'));
            $previous = $ulid;
        }
    }

    public function testCreateFromDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.294208');
        $ulid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $ulid->getDateTime());
        $this->assertSame('2022-09-25 17:32:12.294000', $ulid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('01GDTV9RM6', substr($ulid->toString(), 0, 10));
    }

    public function testCreateFromMaximumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('@281474976710.655000');
        $ulid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $ulid->getDateTime());

        $this->assertSame('10889-08-02 05:31:50.655000', $ulid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('7ZZZZZZZZZ', substr($ulid->toString(), 0, 10));
    }

    public function testCreateFromDateTimeAcceptsMicrosecondsPastTheLastMillisecond(): void
    {
        $ulid = $this->factory->createFromDateTime(new DateTimeImmutable('@281474976710.655999'));

        $this->assertSame('10889-08-02 05:31:50.655000', $ulid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('7ZZZZZZZZZ', substr($ulid->toString(), 0, 10));
    }

    public function testCreateFromMinimumDateTime(): void
    {
        $dateTime = new DateTimeImmutable('1970-01-01 00:00:00.000000');
        $ulid = $this->factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $ulid->getDateTime());

        // We lose up to 7+ minutes of time with UUID version 2.
        $this->assertSame('1970-01-01 00:00:00.000000', $ulid->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('0000000000', substr($ulid->toString(), 0, 10));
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
            'The date exceeds the maximum value allowed for ULIDs: 10889-08-02 05:31:50.656000 +00:00',
        );

        $this->factory->createFromDateTime($dateTime);
    }

    public function testCreateFromDateTimeThrowsExceptionForTheSecondAfterTheLastOne(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date exceeds the maximum value allowed for ULIDs: 10889-08-02 05:31:51.000000 +00:00',
        );

        $this->factory->createFromDateTime(new DateTimeImmutable('@281474976711'));
    }

    /**
     * @param non-empty-string $bytes
     */
    #[DataProvider('createFromUuidProvider')]
    public function testCreateFromUuid(string $bytes): void
    {
        $ulidFactory = new UlidFactory();
        $uuidFactory = new UuidFactory();
        $uuid = $uuidFactory->createFromBytes($bytes)->toTypedUuid();
        $ulid = $ulidFactory->createFromUuid($uuid);

        $this->assertSame($bytes, $ulid->toBytes());
    }

    /**
     * @param non-empty-string $bytes
     */
    #[DataProvider('createFromUuidComparableProvider')]
    public function testCreateFromUuidSortsWithTheUuid(string $bytes): void
    {
        $ulidFactory = new UlidFactory();
        $uuidFactory = new UuidFactory();
        $uuid = $uuidFactory->createFromBytes($bytes)->toTypedUuid();
        $ulid = $ulidFactory->createFromUuid($uuid);

        $this->assertSame(0, $uuid->compareTo($ulid));
        $this->assertSame(0, $ulid->compareTo($uuid));
    }

    public function testCreateFromUuidUsesTheValueOfAMicrosoftGuid(): void
    {
        $ulidFactory = new UlidFactory();
        $guids = [
            new MicrosoftGuid('27433d43-011d-4a6a-c161-1550863792c9'),
            new MicrosoftGuid("\x43\x3d\x43\x27\x1d\x01\x6a\x4a\xc1\x61\x15\x50\x86\x37\x92\xc9"),
        ];

        foreach ($guids as $guid) {
            $ulid = $ulidFactory->createFromUuid($guid);

            $this->assertSame('27433d43011d4a6ac1611550863792c9', $ulid->toHexadecimal());
            $this->assertSame(
                "\x27\x43\x3d\x43\x01\x1d\x4a\x6a\xc1\x61\x15\x50\x86\x37\x92\xc9",
                $ulid->toBytes(),
            );
            $this->assertSame($guid->toInteger(), $ulid->toInteger());
            $this->assertSame($guid->getSortKey(), $ulid->getSortKey());
            $this->assertSame('27433d43-011d-4a6a-c161-1550863792c9', $ulid->toUuid()->toString());
            $this->assertSame(0, $ulid->compareTo($guid));
            $this->assertSame(0, $guid->compareTo($ulid));
            $this->assertTrue($ulid->toUuid()->equals($guid));
        }
    }

    /**
     * @return list<array{bytes: non-empty-string}>
     */
    public static function createFromUuidProvider(): array
    {
        return [
            // Max UUID
            ['bytes' => "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff"],

            // Nil UUID
            ['bytes' => "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"],

            // Standard UUIDs
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x1f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\x00\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x3f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x4f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x5f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x6f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x7f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x8f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],

            // Microsoft GUIDs
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x1f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x2f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x3f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x4f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x5f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x6f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x7f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x8f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],

            // Nonstandard UUIDs
            ['bytes' => "\x00\x11\x22\x33\x00\x11\x22\x33\x00\x11\x22\x33\x00\x11\x22\x33"],
        ];
    }

    /**
     * @return list<array{bytes: non-empty-string}>
     */
    public static function createFromUuidComparableProvider(): array
    {
        return [
            // Max UUID
            ['bytes' => "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff"],

            // Nil UUID
            ['bytes' => "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"],

            // Standard UUIDs
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x1f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x2f\xff\x8f\x00\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x3f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x4f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x5f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x6f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x7f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x8f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"],

            // Microsoft GUIDs
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x1f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x2f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x3f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x4f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x5f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x6f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x7f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],
            ['bytes' => "\xff\xff\xff\xff\xff\xff\x8f\xff\xcf\xff\xff\xff\xff\xff\xff\xff"],

            // Nonstandard UUIDs
            ['bytes' => "\x00\x11\x22\x33\x00\x11\x22\x33\x00\x11\x22\x33\x00\x11\x22\x33"],
        ];
    }

    public function testMax(): void
    {
        $ulid = $this->factory->max();

        $this->assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', $ulid->toString());
    }

    public function testNil(): void
    {
        $ulid = $this->factory->nil();

        $this->assertSame('00000000000000000000000000', $ulid->toString());
    }

    public function testUppercaseHexadecimalGivesLowercaseHexadecimal(): void
    {
        $ulid = new Ulid('017F21CFD12946A1B2C3D4E5F6071829');

        $this->assertSame('017f21cfd12946a1b2c3d4e5f6071829', $ulid->toHexadecimal());
    }

    public function testLowercaseUlidGivesTheSameIntegerAsUppercase(): void
    {
        $this->assertSame(
            (string) (new Ulid('01FWHWZM99ANGCF35CCBYCDH1Z'))->toInteger(),
            (string) (new Ulid('01fwhwzm99angcf35ccbycdh1z'))->toInteger(),
        );
    }

    public function testUppercaseMaxHexadecimalIsAMaxUlid(): void
    {
        $ulid = new MaxUlid('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFF');

        $this->assertSame('ffffffffffffffffffffffffffffffff', $ulid->toHexadecimal());
    }
}
