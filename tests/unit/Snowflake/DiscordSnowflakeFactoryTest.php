<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Snowflake\DiscordSnowflakeFactory;
use Ramsey\Identifier\Snowflake\Epoch;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function sprintf;

class DiscordSnowflakeFactoryTest extends TestCase
{
    private DiscordSnowflakeFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new DiscordSnowflakeFactory(15, 30);
    }

    public function testCreateWithFactoryDeterministicValues(): void
    {
        ReplacedFunctions::returns('microtime', 1420070400.000);
        ReplacedFunctions::returns('random_int', 0);
        $factory = new DiscordSnowflakeFactory(0, 0);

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
        $factory = new DiscordSnowflakeFactory(1, 2);
        $snowflake = $factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $snowflake->getDateTime());
        $this->assertSame('2022-09-25 17:32:12.345000', $snowflake->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('0e34ba8cae422001', $snowflake->toHexadecimal());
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

        $this->assertSame('109095379866935079', $snowflake->toString());
    }

    public function testCreateFromBytesWithMaxValue(): void
    {
        $snowflake = $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\xff\xff");

        $this->assertSame('18446744073709551615', $snowflake->toString());
    }

    public function testCreateFromBytesWithPhpIntMaxValue(): void
    {
        $snowflake = $this->factory->createFromBytes("\x7f\xff\xff\xff\xff\xff\xff\xff");

        $this->assertSame('9223372036854775807', $snowflake->toString());
    }

    public function testCreateFromBytesWithMinValue(): void
    {
        $snowflake = $this->factory->createFromBytes("\x00\x00\x00\x00\x00\x00\x00\x00");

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

        $this->assertSame('109095379866935079', $snowflake->toString());
    }

    public function testCreateFromHexadecimalWithMaxValue(): void
    {
        $snowflake = $this->factory->createFromHexadecimal('ffffffffffffffff');

        $this->assertSame('18446744073709551615', $snowflake->toString());
    }

    public function testCreateFromHexadecimalWithPhpIntMaxValue(): void
    {
        $snowflake = $this->factory->createFromHexadecimal('7fffffffffffffff');

        $this->assertSame('9223372036854775807', $snowflake->toString());
    }

    public function testCreateFromHexadecimalWithMinValue(): void
    {
        $snowflake = $this->factory->createFromHexadecimal('0000000000000000');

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

    /**
     * @param int<0, max> | numeric-string $input
     */
    #[DataProvider('createFromIntegerInvalidIntegerProvider')]
    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(int | string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid Snowflake: "%s"', ReadableValue::ofString((string) $input)));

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
        $factory = new DiscordSnowflakeFactory(15, 30);
        $previous = $factory->create();

        // This is 4095 * 2 + 1, so that we loop through the clock sequence
        // twice.
        for ($i = 0; $i < 8191; $i++) {
            $current = $factory->create();
            $this->assertTrue(
                $current->compareTo($previous) > 0,
                sprintf(
                    'Expected %s to be greater than %s at iteration %d',
                    $current->toInteger(),
                    $previous->toInteger(),
                    $i,
                ),
            );
            $previous = $current;
        }
    }

    public function testCreateEachSnowflakeFromSameDateTimeIsMonotonicallyIncreasing(): void
    {
        $factory = new DiscordSnowflakeFactory(15, 30);
        // A fixed date-time, far enough from the end of its second that the
        // milliseconds the factory moves ahead by stay within that second.
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $previous = $factory->createFromDateTime($dateTime);

        // This is 4095 * 2 + 1, so that we loop through the clock sequence
        // twice.
        for ($i = 0; $i < 8191; $i++) {
            $current = $factory->createFromDateTime($dateTime);
            $this->assertTrue(
                $current->compareTo($previous) > 0,
                sprintf(
                    'Expected %s to be greater than %s at iteration %d',
                    $current->toInteger(),
                    $previous->toInteger(),
                    $i,
                ),
            );
            $this->assertSame($dateTime->format('Y-m-d H:i:s'), $current->getDateTime()->format('Y-m-d H:i:s'));
            $previous = $current;
        }
    }

    public function testCreateFromDateThrowsExceptionForTooEarlyTimestamp(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Timestamp may not be earlier than the Discord epoch, 2015-01-01T00:00:00.000+00:00',
        );

        $this->factory->createFromDateTime(new DateTimeImmutable('2014-12-31 23:59:59.999'));
    }

    public function testCreateFromDateTimeForOutOfBoundsDateTime(): void
    {
        ReplacedFunctions::returns('random_int', 0x0fff);
        $factory = new DiscordSnowflakeFactory(0x1f, 0x1f);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Discord Snowflakes cannot have a date-time greater than 2154-05-15T07:35:11.103+00:00',
        );

        $factory->createFromDateTime(new DateTimeImmutable('2154-05-15 07:35:11.104'));
    }

    public function testCreateFromDateTimeWithMaxValuesReturnsMaxIdentifier(): void
    {
        ReplacedFunctions::returns('random_int', 0x0fff);
        $factory = new DiscordSnowflakeFactory(0x1f, 0x1f);
        $snowflake = $factory->createFromDateTime(new DateTimeImmutable('2154-05-15 07:35:11.103'));

        $this->assertSame('18446744073709551615', $snowflake->toInteger());
    }

    public function testConstructorRollsOverWorkerAndProcessIds(): void
    {
        ReplacedFunctions::returns('microtime', 1704067200.0);
        ReplacedFunctions::returns('random_int', 0);
        $rolledOver = new DiscordSnowflakeFactory(0x20, 0x20);
        $zero = new DiscordSnowflakeFactory(0, 0);

        $this->assertSame($zero->create()->toString(), $rolledOver->create()->toString());
    }

    public function testConstructorRefusesANegativeWorkerId(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The worker identifier must not be negative; received -1');

        // @phpstan-ignore argument.type (the factory must refuse an identifier its annotation forbids)
        new DiscordSnowflakeFactory(-1, 0);
    }

    public function testConstructorRefusesANegativeProcessId(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The process identifier must not be negative; received -1');

        // @phpstan-ignore argument.type (the factory must refuse an identifier its annotation forbids)
        new DiscordSnowflakeFactory(0, -1);
    }

    public function testCreateFromDateTimeReturnsToTheTimeOnceItPassesTheTimestamp(): void
    {
        $time = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $oneLater = new DateTimeImmutable('2022-09-25 17:32:12.346');
        $twoLater = new DateTimeImmutable('2022-09-25 17:32:12.347');
        $milliseconds = 1664127132345 - Epoch::Discord->value;

        // Each millisecond begins its sequence at a random number.
        ReplacedFunctions::returns('random_int', 0x0fff, 3, 9);
        $factory = new DiscordSnowflakeFactory(0, 0);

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
        $milliseconds = 1664127132345 - Epoch::Discord->value;

        ReplacedFunctions::returns('random_int', 0x0fff, 20);
        $factory = new DiscordSnowflakeFactory(0, 0);

        $this->assertSame($milliseconds << 22 | 0x0fff, $factory->createFromDateTime($time)->toInteger());
        $this->assertSame($milliseconds + 5 << 22 | 20, $factory->createFromDateTime($later)->toInteger());

        // The time went backward to a millisecond that has had its largest
        // sequence value.
        $this->assertSame($milliseconds << 22 | 0, $factory->createFromDateTime($time)->toInteger());
        $this->assertSame($milliseconds << 22 | 1, $factory->createFromDateTime($time)->toInteger());
    }

    public function testCreateFromDateTimeThrowsWhenTheTimestampMustMovePastTheLatestMillisecond(): void
    {
        $latest = new DateTimeImmutable('2154-05-15 07:35:11.103');
        ReplacedFunctions::returns('random_int', 0x0fff);
        $factory = new DiscordSnowflakeFactory(0, 0);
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
        $factory = new DiscordSnowflakeFactory(0, 0);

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

        $snowflake = (new DiscordSnowflakeFactory(0, 0))->create();

        $this->assertSame(1664127132345 - Epoch::Discord->value << 22 | 7, $snowflake->toInteger());
        $this->assertSame('2022-09-25 17:32:12.345000', $snowflake->getDateTime()->format('Y-m-d H:i:s.u'));
    }

    public function testCreateAndCreateFromDateTimeCountOneSequence(): void
    {
        $milliseconds = 1664127132345 - Epoch::Discord->value;
        ReplacedFunctions::returns('microtime', 1664127132.345);
        ReplacedFunctions::returns('random_int', 7);
        $factory = new DiscordSnowflakeFactory(0, 0);

        $this->assertSame($milliseconds << 22 | 7, $factory->create()->toInteger());
        $this->assertSame(
            $milliseconds << 22 | 8,
            $factory->createFromDateTime(new DateTimeImmutable('2022-09-25 17:32:12.345'))->toInteger(),
        );
        $this->assertSame($milliseconds << 22 | 9, $factory->create()->toInteger());
    }

    public function testEachFactoryCountsItsOwnSequence(): void
    {
        $milliseconds = 1664127132345 - Epoch::Discord->value;
        ReplacedFunctions::returns('microtime', 1664127132.345);
        ReplacedFunctions::returns('random_int', 7, 100);
        $first = new DiscordSnowflakeFactory(0, 0);
        $second = new DiscordSnowflakeFactory(0, 0);

        $this->assertSame($milliseconds << 22 | 7, $first->create()->toInteger());
        $this->assertSame($milliseconds << 22 | 100, $second->create()->toInteger());
        $this->assertSame($milliseconds << 22 | 8, $first->create()->toInteger());
        $this->assertSame($milliseconds << 22 | 101, $second->create()->toInteger());
    }

    public function testCreateAtTheLatestTime(): void
    {
        ReplacedFunctions::returns('microtime', 5818116911.103);
        ReplacedFunctions::returns('random_int', 0);

        $snowflake = (new DiscordSnowflakeFactory(0, 0))->create();

        $this->assertSame('5818116911.103', $snowflake->getDateTime()->format('U.v'));
    }

    public function testCreateThrowsWhenTheSystemTimeIsBeforeTheEpoch(): void
    {
        ReplacedFunctions::returns('microtime', 1420070399.999);
        $factory = new DiscordSnowflakeFactory(0, 0);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is before 2015-01-01T00:00:00.000+00:00, the first time the factory can use',
        );

        $factory->create();
    }

    public function testCreateThrowsWhenTheSystemTimeIsAfterTheLatestTime(): void
    {
        ReplacedFunctions::returns('microtime', 5818116911.104);
        $factory = new DiscordSnowflakeFactory(0, 0);

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is after 2154-05-15T07:35:11.103+00:00, the last time the factory can use',
        );

        $factory->create();
    }

    public function testCreateThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('No random numbers');
        ReplacedFunctions::throws('random_int', $failure);
        $factory = new DiscordSnowflakeFactory(0, 0);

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
        $factory = new DiscordSnowflakeFactory(0, 0);

        // The factory was made when the function did not exist, so it does not
        // call it.
        ReplacedFunctions::replace('microtime', static fn (): never => throw new LogicException('Unexpected call'));

        $before = new DateTimeImmutable('-1 second');
        $dateTime = $factory->create()->getDateTime();
        $after = new DateTimeImmutable('+1 second');

        $this->assertGreaterThan($before, $dateTime);
        $this->assertLessThan($after, $dateTime);
    }

    public function testCreateFromDateTimeAtTheEpoch(): void
    {
        ReplacedFunctions::returns('random_int', 3);
        $factory = new DiscordSnowflakeFactory(0, 0);

        $snowflake = $factory->createFromDateTime(new DateTimeImmutable(Epoch::Discord->toIso8601()));

        $this->assertSame(3, $snowflake->toInteger());
    }
}
