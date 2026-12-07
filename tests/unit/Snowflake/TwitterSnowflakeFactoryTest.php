<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Service\Clock\ClockSequence;
use Ramsey\Identifier\Service\Clock\FrozenClock;
use Ramsey\Identifier\Service\Clock\FrozenClockSequence;
use Ramsey\Identifier\Snowflake\Epoch;
use Ramsey\Identifier\Snowflake\TwitterSnowflakeFactory;
use Ramsey\Test\Identifier\TestCase;

use function array_map;
use function count;
use function sprintf;

class TwitterSnowflakeFactoryTest extends TestCase
{
    private TwitterSnowflakeFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new TwitterSnowflakeFactory(511);
    }

    public function testCreateWithFactoryDeterministicValues(): void
    {
        $factory = new TwitterSnowflakeFactory(
            0,
            new FrozenClock(new DateTimeImmutable('2010-11-04 01:42:54.657')),
            new FrozenClockSequence(0),
        );

        $snowflake = $factory->create();

        $this->assertSame('0000000000000000', $snowflake->toHexadecimal());
        $this->assertSame('0', $snowflake->toString());
        $this->assertSame("\x00\x00\x00\x00\x00\x00\x00\x00", $snowflake->toBytes());
        $this->assertSame(0, $snowflake->toInteger());
    }

    public function testCreateFromDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345678');
        $factory = new TwitterSnowflakeFactory(512, sequence: new FrozenClockSequence(1));
        $snowflake = $factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $snowflake->getDateTime());
        $this->assertSame('2022-09-25 17:32:12.345000', $snowflake->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('15d849f7be200001', $snowflake->toHexadecimal());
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
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Twitter Snowflakes are limited to a 41-bit timestamp; '
            . 'the timestamp in "18446744073709551615" is greater than 41-bits',
        );

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\xff\xff");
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
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Twitter Snowflakes are limited to a 41-bit timestamp; '
            . 'the timestamp in "18446744073709551615" is greater than 41-bits',
        );

        $this->factory->createFromHexadecimal('ffffffffffffffff');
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

    #[DataProvider('createFromIntegerInvalidIntegerProvider')]
    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(int | string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid Snowflake: "%s"', $input));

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

        $this->assertSame($expected, $snowflake->toInteger());
    }

    /**
     * @return list<array{value: int | numeric-string, expected: int | numeric-string}>
     */
    public static function createFromIntegerProvider(): array
    {
        return [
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
            'Timestamp may not be earlier than the Twitter epoch, 2010-11-04T01:42:54.657+00:00',
        );

        $this->factory->createFromDateTime(new DateTimeImmutable('2010-11-04 01:42:54.656'));
    }

    public function testCreateFromDateTimeForOutOfBoundsDateTime(): void
    {
        $factory = new TwitterSnowflakeFactory(0x3ff, sequence: new FrozenClockSequence(0xfff));

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Twitter Snowflakes cannot have a date-time greater than 2080-07-10T17:30:30.208+00:00',
        );

        $factory->createFromDateTime(new DateTimeImmutable('2080-07-10 17:30:30.209'));
    }

    public function testCreateFromDateTimeWithMaxValuesReturnsMaxIdentifier(): void
    {
        $factory = new TwitterSnowflakeFactory(0x3ff, sequence: new FrozenClockSequence(0xfff));
        $snowflake = $factory->createFromDateTime(new DateTimeImmutable('2080-07-10 17:30:30.208'));

        $this->assertSame(0x7fffffffffffffff, $snowflake->toInteger());
    }

    public function testConstructorRollsOverIdentifier(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable(Epoch::Twitter->toIso8601()));
        $rolledOver = new TwitterSnowflakeFactory(0x0400, $clock, new FrozenClockSequence(0));
        $zero = new TwitterSnowflakeFactory(0, $clock, new FrozenClockSequence(0));

        $this->assertSame($zero->create()->toString(), $rolledOver->create()->toString());
    }

    public function testConstructorRefusesANegativeMachineId(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The machine identifier must not be negative; received -1');

        // @phpstan-ignore argument.type (the factory must refuse an identifier its annotation forbids)
        new TwitterSnowflakeFactory(-1);
    }

    public function testCreateFromDateTimeReturnsToTheTimeOnceItPassesTheTimestamp(): void
    {
        $time = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $oneLater = new DateTimeImmutable('2022-09-25 17:32:12.346');
        $twoLater = new DateTimeImmutable('2022-09-25 17:32:12.347');
        $milliseconds = 1664127132345 - Epoch::Twitter->value;

        /** @var list<DateTimeInterface | null> $asked */
        $asked = [];
        $sequence = $this->mockery(ClockSequence::class);
        $sequence
            ->expects('next')
            ->times(5)
            ->andReturnUsing(
                function (?string $state, ?DateTimeInterface $dateTime) use (&$asked): int {
                    $asked[] = $dateTime;

                    return [0x0fff, 3, 4, 5, 6][count($asked) - 1];
                },
            );

        $factory = new TwitterSnowflakeFactory(0, sequence: $sequence);

        // The largest sequence value moves the timestamp one millisecond ahead
        // for the Snowflakes that follow.
        $this->assertSame($milliseconds << 22 | 0x0fff, $factory->createFromDateTime($time)->toInteger());
        $this->assertSame($milliseconds + 1 << 22 | 3, $factory->createFromDateTime($time)->toInteger());

        // The time has reached the timestamp and has not passed it.
        $this->assertSame($milliseconds + 1 << 22 | 4, $factory->createFromDateTime($oneLater)->toInteger());

        // The time has passed the timestamp.
        $this->assertSame($milliseconds + 2 << 22 | 5, $factory->createFromDateTime($twoLater)->toInteger());

        // A time earlier than the one before it is used as given.
        $this->assertSame($milliseconds + 1 << 22 | 6, $factory->createFromDateTime($oneLater)->toInteger());

        // The sequence is asked for the millisecond of each timestamp.
        $this->assertSame($time, $asked[0]);
        $this->assertSame(
            ['12.345', '12.346', '12.346', '12.347', '12.346'],
            array_map(static fn (?DateTimeInterface $dateTime): ?string => $dateTime?->format('s.v'), $asked),
        );
        $this->assertSame($oneLater, $asked[2]);
        $this->assertSame($twoLater, $asked[3]);
        $this->assertSame($oneLater, $asked[4]);
    }

    public function testCreateFromDateTimeUsesOnlyTheBitsOfTheSequenceValue(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $expected = new TwitterSnowflakeFactory(0, sequence: new FrozenClockSequence(3));
        $factory = new TwitterSnowflakeFactory(0, sequence: new FrozenClockSequence(0x1003));

        $this->assertSame(
            $expected->createFromDateTime($dateTime)->toInteger(),
            $factory->createFromDateTime($dateTime)->toInteger(),
        );
    }

    public function testCreateFromDateTimeRefusesATimestampPastTheLatestMillisecond(): void
    {
        $latest = new DateTimeImmutable('2080-07-10 17:30:30.208');
        $factory = new TwitterSnowflakeFactory(0, sequence: new FrozenClockSequence(0x0fff));
        $factory->createFromDateTime($latest);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid Snowflake');

        $factory->createFromDateTime($latest);
    }

    public function testCreateFromDateTimeAsksTheSequenceForTheInstantOfTheTimestampWhenTheClockGoesBack(): void
    {
        $time = new DateTimeImmutable('2026-11-01 01:59:59.999', new DateTimeZone('America/Chicago'));

        /** @var list<DateTimeInterface | null> $asked */
        $asked = [];
        $sequence = $this->mockery(ClockSequence::class);
        $sequence
            ->expects('next')
            ->times(2)
            ->andReturnUsing(
                function (?string $state, ?DateTimeInterface $dateTime) use (&$asked): int {
                    $asked[] = $dateTime;

                    return [0x0fff, 3][count($asked) - 1];
                },
            );

        $factory = new TwitterSnowflakeFactory(0, sequence: $sequence);

        // The largest sequence value moves the timestamp one millisecond ahead,
        // and the sequence is asked for the instant of that millisecond, even
        // though the date-time is in the last millisecond before the clock goes
        // back one hour.
        $factory->createFromDateTime($time);
        $factory->createFromDateTime($time);

        $this->assertSame('1793516399.999', $asked[0]?->format('U.v'));
        $this->assertSame('1793516400.000', $asked[1]?->format('U.v'));
    }
}
