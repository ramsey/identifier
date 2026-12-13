<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Snowflake\GenericSnowflake;
use Ramsey\Identifier\Snowflake\GenericSnowflakeFactory;
use Ramsey\Identifier\Snowflake\Internal\Time;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function serialize;
use function sprintf;

use const PHP_INT_MAX;
use const PHP_INT_MIN;

class GenericSnowflakeFactoryTest extends TestCase
{
    private const int EPOCH_OFFSET = 946684800000;

    private GenericSnowflakeFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new GenericSnowflakeFactory(15, self::EPOCH_OFFSET);
    }

    public function testCreate(): void
    {
        $snowflake = $this->factory->create();

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
    }

    public function testCreateWithFactoryDeterministicValues(): void
    {
        ReplacedFunctions::returns('microtime', 946684800.000);
        ReplacedFunctions::returns('random_int', 0);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $snowflake = $factory->create();

        $this->assertSame('0000000000000000', $snowflake->toHexadecimal());
        $this->assertSame('0', $snowflake->toString());
        $this->assertSame("\x00\x00\x00\x00\x00\x00\x00\x00", $snowflake->toBytes());
        $this->assertSame(0, $snowflake->toInteger());
    }

    public function testCreateFromDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345678');
        ReplacedFunctions::returns('random_int', 1);
        $factory = new GenericSnowflakeFactory(1, self::EPOCH_OFFSET);
        $snowflake = $factory->createFromDateTime($dateTime);

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertNotSame($dateTime, $snowflake->getDateTime());
        $this->assertSame('2022-09-25 17:32:12.345000', $snowflake->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('29c2b94dae401001', $snowflake->toHexadecimal());
    }

    public function testCreateFromStringRefusesLeadingZero(): void
    {
        $this->expectException(InvalidArgument::class);

        $this->factory->createFromString('0123');
    }

    public function testCreateFromStringRefusesLeadingZeroAboveMaximum(): void
    {
        $this->expectException(InvalidArgument::class);

        $this->factory->createFromString('018446744073709551616');
    }

    public function testCreateFromBytes(): void
    {
        $snowflake = $this->factory->createFromBytes("\x01\x83\x95\xab\x83\x9a\xdf\x27");

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('109095379866935079', $snowflake->toString());
    }

    public function testCreateFromBytesWithMaxValue(): void
    {
        $snowflake = $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\xff\xff");

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('18446744073709551615', $snowflake->toString());
    }

    public function testCreateFromBytesWithPhpIntMaxValue(): void
    {
        $snowflake = $this->factory->createFromBytes("\x7f\xff\xff\xff\xff\xff\xff\xff");

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('9223372036854775807', $snowflake->toString());
    }

    public function testCreateFromBytesWithMinValue(): void
    {
        $snowflake = $this->factory->createFromBytes("\x00\x00\x00\x00\x00\x00\x00\x00");

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('0', $snowflake->toString());
    }

    public function testCreateFromBytesThrowsException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be an 8-byte octet string');

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromHexadecimal(): void
    {
        $snowflake = $this->factory->createFromHexadecimal('018395ab839adf27');

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('109095379866935079', $snowflake->toString());
    }

    public function testCreateFromHexadecimalWithMaxValue(): void
    {
        $snowflake = $this->factory->createFromHexadecimal('ffffffffffffffff');

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('18446744073709551615', $snowflake->toString());
    }

    public function testCreateFromHexadecimalWithPhpIntMaxValue(): void
    {
        $snowflake = $this->factory->createFromHexadecimal('7fffffffffffffff');

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('9223372036854775807', $snowflake->toString());
    }

    public function testCreateFromHexadecimalWithMinValue(): void
    {
        $snowflake = $this->factory->createFromHexadecimal('0000000000000000');

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('0', $snowflake->toString());
    }

    public function testCreateFromHexadecimalThrowsExceptionForWrongLength(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-character hexadecimal string');

        $this->factory->createFromHexadecimal('fffffffffffffffffffffffffffffffff');
    }

    public function testCreateFromHexadecimalThrowsExceptionForNonHexadecimal(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-character hexadecimal string');

        $this->factory->createFromHexadecimal('fffffffffffffffg');
    }

    #[DataProvider('createFromIntegerInvalidIntegerProvider')]
    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(int | string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid Snowflake: "%s"', ReadableValue::ofString((string) $input)));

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
            ['input' => 'foobar'],
            ['input' => -1],
            ['input' => '-9223372036854775808'],
            ['input' => -2147483646],
        ];
    }

    /**
     * @param int<0, max> | numeric-string $value
     */
    #[DataProvider('createFromIntegerProvider')]
    public function testCreateFromInteger(int | string $value, int | string $expected): void
    {
        $snowflake = $this->factory->createFromInteger($value);

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame($expected, $snowflake->toInteger());
    }

    /**
     * @return list<array{value: int | numeric-string, expected: int | numeric-string}>
     */
    public static function createFromIntegerProvider(): array
    {
        return [
            ['value' => '18446744073709551615', 'expected' => '18446744073709551615'],
            ['value' => '0', 'expected' => 0],
            ['value' => 0, 'expected' => 0],
            ['value' => 9223372036854775807, 'expected' => 9223372036854775807],
            ['value' => '9223372036854775807', 'expected' => 9223372036854775807],
        ];
    }

    public function testCreateFromString(): void
    {
        $snowflake = $this->factory->createFromString('2147483647');

        $this->assertInstanceOf(GenericSnowflake::class, $snowflake);
        $this->assertSame('2147483647', $snowflake->toString());
    }

    public function testCreateFromStringThrowsExceptionForInvalidString(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid Snowflake: "123.456"');

        $this->factory->createFromString('123.456');
    }

    public function testCreateEachSnowflakeIsMonotonicallyIncreasing(): void
    {
        $previous = $this->factory->create();

        // This is 4095 * 2 + 1, so that we loop through the clock sequence
        // twice.
        for ($i = 0; $i < 8191; $i++) {
            $snowflake = $this->factory->create();
            $this->assertTrue(
                $snowflake->compareTo($previous) > 0,
                sprintf(
                    'Expected %s to be greater than %s at iteration %d',
                    $snowflake->toInteger(),
                    $previous->toInteger(),
                    $i,
                ),
            );
            $previous = $snowflake;
        }
    }

    public function testCreateEachSnowflakeFromSameDateTimeIsMonotonicallyIncreasing(): void
    {
        // A fixed date-time, far enough from the end of its second that the
        // milliseconds the factory moves ahead by stay within that second.
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345');

        $previous = $this->factory->createFromDateTime($dateTime);

        // This is 4095 * 2 + 1, so that we loop through the clock sequence
        // twice.
        for ($i = 0; $i < 8191; $i++) {
            $snowflake = $this->factory->createFromDateTime($dateTime);
            $this->assertTrue(
                $snowflake->compareTo($previous) > 0,
                sprintf(
                    'Expected %s to be greater than %s at iteration %d',
                    $snowflake->toInteger(),
                    $previous->toInteger(),
                    $i,
                ),
            );
            $this->assertSame($dateTime->format('Y-m-d H:i:s'), $snowflake->getDateTime()->format('Y-m-d H:i:s'));
            $previous = $snowflake;
        }
    }

    public function testCreateFromDateThrowsExceptionForTooEarlyTimestamp(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Timestamp may not be earlier than the epoch, 2000-01-01T00:00:00.000+00:00',
        );

        $this->factory->createFromDateTime(new DateTimeImmutable('1999-12-31 23:59:59.999'));
    }

    public function testCreateFromDateTimeForOutOfBoundsDateTime(): void
    {
        ReplacedFunctions::returns('random_int', 0xfff);
        $factory = new GenericSnowflakeFactory(0x3ff, self::EPOCH_OFFSET);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Snowflakes with epoch offset 946684800000 cannot have a date-time greater than '
            . '2139-05-15T07:35:11.103+00:00',
        );

        $factory->createFromDateTime(new DateTimeImmutable('2139-05-15 07:35:11.104'));
    }

    #[TestWith([PHP_INT_MIN, '@-9223372036858375.808'], 'the smallest offset, one hour before its epoch')]
    #[TestWith([PHP_INT_MIN, '@-9223372036854775.808'], 'the smallest offset, at its epoch')]
    #[TestWith([PHP_INT_MIN + 500, '@-9223372036854775.308'], 'an offset 500 ms above the smallest, at its epoch')]
    #[TestWith([9223367638808264703, '@9223372036854775.000'], 'an offset whose latest date-time cannot be counted')]
    #[TestWith([PHP_INT_MAX, '@9223372036854775.807'], 'the largest offset, at its epoch')]
    #[TestWith([PHP_INT_MAX, '@9223372036854775.808'], 'the largest offset, one millisecond after its epoch')]
    #[TestWith([PHP_INT_MAX, '@9223372036858375.807'], 'the largest offset, one hour after its epoch')]
    public function testCreateFromDateTimeThrowsExceptionWhenDateTimeCannotBeCounted(
        int $epochOffset,
        string $dateTime,
    ): void {
        $factory = new GenericSnowflakeFactory(1, $epochOffset);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('is too far from the Unix Epoch to count in milliseconds');

        $factory->createFromDateTime(new DateTimeImmutable($dateTime));
    }

    public function testCreateFromDateTimeNamesTheLatestDateTimeWhenDateTimeCannotBeCounted(): void
    {
        $factory = new GenericSnowflakeFactory(1, 0);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Snowflakes with epoch offset 0 cannot have a date-time greater than 2109-05-15T07:35:11.103+00:00',
        );

        $factory->createFromDateTime(new DateTimeImmutable('@9223372036858375.807'));
    }

    public function testCreateFromDateTimeNamesTheDateTimeThatCannotBeCounted(): void
    {
        $factory = new GenericSnowflakeFactory(1, PHP_INT_MAX);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'The date-time 292278994-08-17T07:12:55.808+00:00 is too far from the Unix Epoch to count in milliseconds',
        );

        $factory->createFromDateTime(new DateTimeImmutable('@9223372036854775.808'));
    }

    #[TestWith([9223367638808263896, '@9223372036854774.999'], 'the last date-time counted exactly')]
    #[TestWith([-9223372036854775000, '@-9223372036854775.000'], 'the first date-time counted exactly')]
    public function testCreateFromDateTimeForDateTimeAtTheEdgeOfWhatCanBeCounted(
        int $epochOffset,
        string $dateTime,
    ): void {
        $factory = new GenericSnowflakeFactory(1, $epochOffset);
        $expected = new DateTimeImmutable($dateTime);

        $snowflake = $factory->createFromDateTime($expected);

        $this->assertSame($expected->format('U.v'), $snowflake->getDateTime()->format('U.v'));
    }

    public function testCreateFromDateTimeWithMaxValuesReturnsMaxIdentifier(): void
    {
        ReplacedFunctions::returns('random_int', 0xfff);
        $factory = new GenericSnowflakeFactory(0x3ff, self::EPOCH_OFFSET);
        $snowflake = $factory->createFromDateTime(new DateTimeImmutable('2139-05-15 07:35:11.103'));

        $this->assertSame('18446744073709551615', $snowflake->toInteger());
    }

    #[DataProvider('dateTimeBeforeUnixEpochProvider')]
    public function testCreateFromDateTimeBeforeUnixEpoch(int $epochOffset, string $dateTime): void
    {
        $factory = new GenericSnowflakeFactory(1, $epochOffset);
        $snowflake = $factory->createFromDateTime(new DateTimeImmutable($dateTime));

        $this->assertSame($dateTime, $snowflake->getDateTime()->format('Y-m-d H:i:s.v'));
    }

    /**
     * @return list<array{epochOffset: int, dateTime: string}>
     */
    public static function dateTimeBeforeUnixEpochProvider(): array
    {
        return [
            ['epochOffset' => -500, 'dateTime' => '1969-12-31 23:59:59.900'],
            ['epochOffset' => -1000, 'dateTime' => '1969-12-31 23:59:59.000'],
            ['epochOffset' => -2000, 'dateTime' => '1969-12-31 23:59:58.001'],
            ['epochOffset' => -1000000000000, 'dateTime' => '1969-12-31 23:59:59.900'],
            ['epochOffset' => -1000000000000, 'dateTime' => '1960-06-01 12:00:00.250'],
        ];
    }

    #[TestWith([-1, '1969-12-31 23:59:59.998', '1969-12-31T23:59:59.999+00:00'])]
    #[TestWith([-500, '1969-12-31 23:59:59.499', '1969-12-31T23:59:59.500+00:00'])]
    #[TestWith([-1000, '1969-12-31 23:59:58.999', '1969-12-31T23:59:59.000+00:00'])]
    #[TestWith([-1500, '1969-12-31 23:59:58.499', '1969-12-31T23:59:58.500+00:00'])]
    #[TestWith([5, '1970-01-01 00:00:00.004', '1970-01-01T00:00:00.005+00:00'])]
    public function testCreateFromDateTimeThrowsExceptionForDateTimeBeforeEpoch(
        int $epochOffset,
        string $dateTime,
        string $expectedEpoch,
    ): void {
        $factory = new GenericSnowflakeFactory(1, $epochOffset);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Timestamp may not be earlier than the epoch, ' . $expectedEpoch);

        $factory->createFromDateTime(new DateTimeImmutable($dateTime));
    }

    #[TestWith([-98, '2109-05-15 07:35:11.006', '2109-05-15T07:35:11.005+00:00'])]
    #[TestWith([-4398046511603, '1970-01-01 00:00:00.000', '1969-12-31T23:59:59.500+00:00'])]
    #[TestWith([-4398046512103, '1970-01-01 00:00:00.000', '1969-12-31T23:59:59.000+00:00'])]
    public function testCreateFromDateTimeThrowsExceptionForDateTimeAfterLatest(
        int $epochOffset,
        string $dateTime,
        string $expectedLatest,
    ): void {
        $factory = new GenericSnowflakeFactory(1, $epochOffset);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf(
            'Snowflakes with epoch offset %d cannot have a date-time greater than %s',
            $epochOffset,
            $expectedLatest,
        ));

        $factory->createFromDateTime(new DateTimeImmutable($dateTime));
    }

    public function testConstructorRollsOverNodeId(): void
    {
        ReplacedFunctions::returns('microtime', 1704067200.0);
        ReplacedFunctions::returns('random_int', 0);
        $rolledOver = new GenericSnowflakeFactory(0x0400, self::EPOCH_OFFSET);
        $zero = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $this->assertSame($zero->create()->toString(), $rolledOver->create()->toString());
    }

    public function testCreateFromBytesWithZeroGivesAnInteger(): void
    {
        $this->assertSame(0, $this->factory->createFromBytes("\x00\x00\x00\x00\x00\x00\x00\x00")->toInteger());
    }

    public function testCreateFromHexadecimalWithLargestSignedValueGivesAnInteger(): void
    {
        $this->assertSame(PHP_INT_MAX, $this->factory->createFromHexadecimal('7fffffffffffffff')->toInteger());
    }

    #[TestWith([0])]
    #[TestWith([Time::MIN_EXACT_UNIX_MILLISECONDS])]
    public function testCreateFromDateTimeThrowsForTimeTooEarlyToCountExactly(int $epochOffset): void
    {
        $factory = new GenericSnowflakeFactory(15, $epochOffset);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Timestamp may not be earlier than the epoch');

        $factory->createFromDateTime(new DateTimeImmutable('@-9300000000000000'));
    }

    public function testCreateFromDateTimeThrowsForTimeTooLateAtTheLargestExactEpoch(): void
    {
        $factory = new GenericSnowflakeFactory(15, Time::MAX_EXACT_UNIX_MILLISECONDS - 0x3ffffffffff);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('cannot have a date-time greater than');

        $factory->createFromDateTime(new DateTimeImmutable('@9300000000000000'));
    }

    public function testCreateFromDateTimeSaysTimeIsTooFarJustPastTheLargestExactEpoch(): void
    {
        $factory = new GenericSnowflakeFactory(15, Time::MAX_EXACT_UNIX_MILLISECONDS - 0x3ffffffffff + 1);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('is too far from the Unix Epoch to count in milliseconds');

        $factory->createFromDateTime(new DateTimeImmutable('@9300000000000000'));
    }

    public function testConstructorRefusesANegativeNodeId(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The node identifier must not be negative; received -1');

        // @phpstan-ignore argument.type (the factory must refuse an identifier its annotation forbids)
        new GenericSnowflakeFactory(-1, self::EPOCH_OFFSET);
    }

    public function testCreateFromDateTimeReturnsToTheTimeOnceItPassesTheTimestamp(): void
    {
        $time = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $oneLater = new DateTimeImmutable('2022-09-25 17:32:12.346');
        $twoLater = new DateTimeImmutable('2022-09-25 17:32:12.347');
        $milliseconds = 1664127132345 - self::EPOCH_OFFSET;

        // Each millisecond begins its sequence at a random number.
        ReplacedFunctions::returns('random_int', 0x0fff, 3, 9);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        // The largest sequence value moves the timestamp one millisecond ahead
        // for the Snowflakes that follow.
        $this->assertSame($milliseconds << 22 | 0x0fff, $factory->createFromDateTime($time)->toInteger());
        $this->assertSame($milliseconds + 1 << 22 | 3, $factory->createFromDateTime($time)->toInteger());

        // The time has reached the timestamp and has not passed it.
        $this->assertSame($milliseconds + 1 << 22 | 4, $factory->createFromDateTime($oneLater)->toInteger());

        // The time has passed the timestamp.
        $this->assertSame($milliseconds + 2 << 22 | 9, $factory->createFromDateTime($twoLater)->toInteger());

        // A time earlier than the one before it is used as given.
        $this->assertSame($milliseconds + 1 << 22 | 5, $factory->createFromDateTime($oneLater)->toInteger());
    }

    public function testCreateFromDateTimeReturnsTheSequenceToZeroAfterItsLargestValue(): void
    {
        $time = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $later = new DateTimeImmutable('2022-09-25 17:32:12.350');
        $milliseconds = 1664127132345 - self::EPOCH_OFFSET;

        ReplacedFunctions::returns('random_int', 0x0fff, 20);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $this->assertSame($milliseconds << 22 | 0x0fff, $factory->createFromDateTime($time)->toInteger());
        $this->assertSame($milliseconds + 5 << 22 | 20, $factory->createFromDateTime($later)->toInteger());

        // The time went backward to a millisecond that has had its largest
        // sequence value.
        $this->assertSame($milliseconds << 22 | 0, $factory->createFromDateTime($time)->toInteger());
        $this->assertSame($milliseconds << 22 | 1, $factory->createFromDateTime($time)->toInteger());
    }

    public function testCreateFromDateTimeThrowsWhenTheTimestampMustMovePastTheLatestMillisecond(): void
    {
        $latest = new DateTimeImmutable('2139-05-15 07:35:11.103');
        ReplacedFunctions::returns('random_int', 0x0fff);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);
        $factory->createFromDateTime($latest);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The timestamp cannot move past the latest time a Snowflake of this kind can have',
        );

        $factory->createFromDateTime($latest);
    }

    public function testCreateFromDateTimeMovesTheTimestampAheadWhenTheClockGoesBack(): void
    {
        $time = new DateTimeImmutable('2026-11-01 01:59:59.999', new DateTimeZone('America/Chicago'));
        ReplacedFunctions::returns('random_int', 0x0fff, 3);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        // The largest sequence value moves the timestamp one millisecond ahead,
        // to the instant of that millisecond, even though the date-time is in
        // the last millisecond before the clock goes back one hour.
        $this->assertSame('1793516399.999', $factory->createFromDateTime($time)->getDateTime()->format('U.v'));
        $this->assertSame('1793516400.000', $factory->createFromDateTime($time)->getDateTime()->format('U.v'));
    }

    public function testCreateReadsTheSystemTime(): void
    {
        ReplacedFunctions::returns('microtime', 1664127132.345678);
        ReplacedFunctions::returns('random_int', 7);

        $snowflake = (new GenericSnowflakeFactory(0, self::EPOCH_OFFSET))->create();

        $this->assertSame(1664127132345 - self::EPOCH_OFFSET << 22 | 7, $snowflake->toInteger());
        $this->assertSame('2022-09-25 17:32:12.345000', $snowflake->getDateTime()->format('Y-m-d H:i:s.u'));
    }

    public function testCreateAndCreateFromDateTimeCountOneSequence(): void
    {
        $milliseconds = 1664127132345 - self::EPOCH_OFFSET;
        ReplacedFunctions::returns('microtime', 1664127132.345);
        ReplacedFunctions::returns('random_int', 7);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $this->assertSame($milliseconds << 22 | 7, $factory->create()->toInteger());
        $this->assertSame(
            $milliseconds << 22 | 8,
            $factory->createFromDateTime(new DateTimeImmutable('2022-09-25 17:32:12.345'))->toInteger(),
        );
        $this->assertSame($milliseconds << 22 | 9, $factory->create()->toInteger());
    }

    public function testEachFactoryCountsItsOwnSequence(): void
    {
        $milliseconds = 1664127132345 - self::EPOCH_OFFSET;
        ReplacedFunctions::returns('microtime', 1664127132.345);
        ReplacedFunctions::returns('random_int', 7, 100);
        $first = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);
        $second = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $this->assertSame($milliseconds << 22 | 7, $first->create()->toInteger());
        $this->assertSame($milliseconds << 22 | 100, $second->create()->toInteger());
        $this->assertSame($milliseconds << 22 | 8, $first->create()->toInteger());
        $this->assertSame($milliseconds << 22 | 101, $second->create()->toInteger());
    }

    public function testCreateAtTheLatestTime(): void
    {
        ReplacedFunctions::returns('microtime', 5344731311.103);
        ReplacedFunctions::returns('random_int', 0);

        $snowflake = (new GenericSnowflakeFactory(0, self::EPOCH_OFFSET))->create();

        $this->assertSame('5344731311.103', $snowflake->getDateTime()->format('U.v'));
    }

    public function testCreateThrowsWhenTheSystemTimeIsBeforeTheEpoch(): void
    {
        ReplacedFunctions::returns('microtime', 946684799.999);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is before 2000-01-01T00:00:00.000+00:00, the first time the factory can use',
        );

        $factory->create();
    }

    public function testCreateThrowsWhenTheSystemTimeIsAfterTheLatestTime(): void
    {
        ReplacedFunctions::returns('microtime', 5344731311.104);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is after 2139-05-15T07:35:11.103+00:00, the last time the factory can use',
        );

        $factory->create();
    }

    public function testCreateThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('No random numbers');
        ReplacedFunctions::throws('random_int', $failure);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        try {
            $factory->create();
            $this->fail('Expected the random source to fail');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get a random number from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testCreateWithoutMicrotime(): void
    {
        ReplacedFunctions::remove('microtime');
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        // The factory was made when the function did not exist, so it does not
        // call it.
        ReplacedFunctions::replace('microtime', static fn (): never => throw new LogicException('Unexpected call'));

        $before = new DateTimeImmutable('-1 second');
        $dateTime = $factory->create()->getDateTime();
        $after = new DateTimeImmutable('+1 second');

        $this->assertGreaterThan($before, $dateTime);
        $this->assertLessThan($after, $dateTime);
    }

    public function testASnowflakeHoldsAnIntegerWhenItsValueFitsOne(): void
    {
        $serialized = 'O:44:"Ramsey\\Identifier\\Snowflake\\GenericSnowflake":2:{s:9:"snowflake";%s;'
            . 's:11:"epochOffset";i:946684800000;}';

        ReplacedFunctions::returns('microtime', 946684800.0);
        ReplacedFunctions::returns('random_int', 0, 0x0fff);
        $factory = new GenericSnowflakeFactory(0, self::EPOCH_OFFSET);

        $this->assertSame(sprintf($serialized, 'i:0'), serialize($factory->create()));
        $this->assertSame(
            sprintf($serialized, 'i:0'),
            serialize($factory->createFromBytes("\x00\x00\x00\x00\x00\x00\x00\x00")),
        );
        $this->assertSame(
            sprintf($serialized, 's:20:"18446744073705361407"'),
            serialize($factory->createFromDateTime(new DateTimeImmutable('2139-05-15 07:35:11.103'))),
        );
    }
}
