<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake;

use Brick\Math\BigInteger;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Exception\TimeSourceFailure;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Snowflake\MastodonSnowflakeFactory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;

use function bin2hex;
use function md5;
use function sprintf;
use function str_repeat;
use function unpack;

class MastodonSnowflakeFactoryTest extends TestCase
{
    private MastodonSnowflakeFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new MastodonSnowflakeFactory('a_database_table');
    }

    public function testCreateWithFactoryDeterministicValues(): void
    {
        ReplacedFunctions::returns('microtime', 0.0);
        ReplacedFunctions::returns('random_bytes', str_repeat("\x00", 16));
        $factory = new MastodonSnowflakeFactory();

        $snowflake = $factory->create();

        // The "e3" (i.e., 227) value is a result of the hashing algorithm used,
        // with 5 added to it for the first Snowflake of the factory. This is
        // what is evaluated:
        //
        //     unpack('n', substr(md5(null . '00000000000000000000000000000000' . 0, true), 0, 2))[1] + 5
        //
        // This evaluates to 227, or "e3" (hexadecimal).
        $this->assertSame('00000000000000e3', $snowflake->toHexadecimal());
        $this->assertSame('227', $snowflake->toString());
        $this->assertSame("\x00\x00\x00\x00\x00\x00\x00\xe3", $snowflake->toBytes());
        $this->assertSame(227, $snowflake->toInteger());
    }

    public function testCreateFromDateTime(): void
    {
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345678');
        ReplacedFunctions::returns('random_bytes', str_repeat("\x00", 16));
        $factory = new MastodonSnowflakeFactory();
        $snowflake = $factory->createFromDateTime($dateTime);

        $this->assertNotSame($dateTime, $snowflake->getDateTime());
        $this->assertSame('2022-09-25 17:32:12.345000', $snowflake->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('018375b4e2b99a3f', $snowflake->toHexadecimal());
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

    public function testSnowflakesCreatedInDifferentMillisecondsAreMonotonicallyIncreasing(): void
    {
        // Mastodon Snowflakes are not guaranteed to be monotonically increasing
        // when generated within the same millisecond, so each date-time is one
        // millisecond after the one before it.
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $previous = $this->factory->createFromDateTime($dateTime);

        for ($i = 1; $i <= 500; $i++) {
            $snowflake = $this->factory->createFromDateTime(
                $dateTime->modify(sprintf('+%d milliseconds', $i)),
            );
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

    public function testCreateFromDateThrowsExceptionForTooEarlyTimestamp(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Timestamp may not be earlier than the Mastodon epoch, 1970-01-01T00:00:00.000+00:00',
        );

        $this->factory->createFromDateTime(new DateTimeImmutable('1969-12-31 23:59:59.999'));
    }

    public function testCreateFromDateTimeForOutOfBoundsDateTime(): void
    {
        $factory = new MastodonSnowflakeFactory();

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Mastodon Snowflakes cannot have a date-time greater than 10889-08-02T05:31:50.655+00:00',
        );

        $factory->createFromDateTime(new DateTimeImmutable('@281474976710.656'));
    }

    public function testCreateFromDateTimeAtTheLatestMillisecond(): void
    {
        ReplacedFunctions::returns('random_bytes', str_repeat('a', 16));
        $factory = new MastodonSnowflakeFactory('statuses');

        $snowflake = $factory->createFromDateTime(new DateTimeImmutable('@281474976710.655'));

        // The timestamp fills the highest 48 bits, so the value is greater
        // than PHP_INT_MAX, and the hash is of its unsigned value.
        $tail = self::sequenceBase('statuses', 'a', '18446744073709486080') + 5 & 0xffff;

        $this->assertSame(sprintf('ffffffffffff%04x', $tail), $snowflake->toHexadecimal());
        $this->assertSame((string) BigInteger::fromBase('ffffffffffff0000', 16)->plus($tail), $snowflake->toInteger());
        $this->assertSame('281474976710.655', $snowflake->getDateTime()->format('U.v'));
    }

    public function testTheSequenceGoesUpByFiveForEachSnowflake(): void
    {
        ReplacedFunctions::returns('microtime', 1704067200.0);
        ReplacedFunctions::returns('random_bytes', str_repeat('a', 16));
        $factory = new MastodonSnowflakeFactory('statuses');

        $first = (int) $factory->create()->toInteger();
        $second = (int) $factory->create()->toInteger();

        // The sequence is not that of one millisecond: it goes on when the
        // time changes.
        $third = (int) $factory->createFromDateTime(new DateTimeImmutable('2024-01-01 00:00:00.001'))->toInteger();

        $this->assertSame(1704067200000, $first >> 16);
        $this->assertSame(1704067200000, $second >> 16);
        $this->assertSame(1704067200001, $third >> 16);

        $base = self::sequenceBase('statuses', 'a', (string) (1704067200000 << 16));
        $nextBase = self::sequenceBase('statuses', 'a', (string) (1704067200001 << 16));

        $this->assertSame($base + 5 & 0xffff, $first & 0xffff);
        $this->assertSame($base + 10 & 0xffff, $second & 0xffff);
        $this->assertSame($nextBase + 15 & 0xffff, $third & 0xffff);
    }

    public function testTheSequenceStaysWithinSixteenBits(): void
    {
        ReplacedFunctions::returns('random_bytes', str_repeat('a', 16));
        $factory = new MastodonSnowflakeFactory();
        $dateTime = new DateTimeImmutable('@0');
        $base = self::sequenceBase(null, 'a', '0');

        // The sequence is 65,535 after 13,107 Snowflakes.
        for ($i = 0; $i < 13106; $i++) {
            $factory->createFromDateTime($dateTime);
        }

        $this->assertSame($base + 65535 & 0xffff, $factory->createFromDateTime($dateTime)->toInteger());

        // It is 65,540 less 65,536 for the one that follows.
        $this->assertSame($base + 4 & 0xffff, $factory->createFromDateTime($dateTime)->toInteger());
        $this->assertSame($base + 9 & 0xffff, $factory->createFromDateTime($dateTime)->toInteger());
    }

    public function testEachFactoryCountsItsOwnSequence(): void
    {
        ReplacedFunctions::returns('random_bytes', str_repeat('a', 16));
        $first = new MastodonSnowflakeFactory();
        $second = new MastodonSnowflakeFactory();
        $dateTime = new DateTimeImmutable('@0');
        $base = self::sequenceBase(null, 'a', '0');

        $this->assertSame($base + 5 & 0xffff, $first->createFromDateTime($dateTime)->toInteger());
        $this->assertSame($base + 10 & 0xffff, $first->createFromDateTime($dateTime)->toInteger());
        $this->assertSame($base + 5 & 0xffff, $second->createFromDateTime($dateTime)->toInteger());
    }

    public function testTheHashIsOfTheTableNameTheRandomBytesAndTheTimestamp(): void
    {
        $requests = [];
        ReplacedFunctions::replace('random_bytes', static function (int $length) use (&$requests): string {
            $requests[] = $length;

            return "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x09\x0a\x0b\x0c\x0d\x0e\xff";
        });
        $dateTime = new DateTimeImmutable('2022-09-25 17:32:12.345');
        $data = '000102030405060708090a0b0c0d0eff' . (1664127132345 << 16);

        /** @var array{1: int} $withTable */
        $withTable = unpack('n', md5('statuses' . $data, true));

        /** @var array{1: int} $withoutTable */
        $withoutTable = unpack('n', md5($data, true));

        $this->assertSame(
            1664127132345 << 16 | $withTable[1] + 5 & 0xffff,
            (new MastodonSnowflakeFactory('statuses'))->createFromDateTime($dateTime)->toInteger(),
        );
        $this->assertSame(
            1664127132345 << 16 | $withoutTable[1] + 5 & 0xffff,
            (new MastodonSnowflakeFactory())->createFromDateTime($dateTime)->toInteger(),
        );
        $this->assertSame([16, 16], $requests);
    }

    public function testCreateAtTheLatestTime(): void
    {
        ReplacedFunctions::returns('microtime', 281474976710.655);

        $snowflake = (new MastodonSnowflakeFactory())->create();

        $this->assertSame('281474976710.655', $snowflake->getDateTime()->format('U.v'));
    }

    public function testCreateThrowsWhenTheSystemTimeIsBeforeTheEpoch(): void
    {
        ReplacedFunctions::returns('microtime', -0.001);
        $factory = new MastodonSnowflakeFactory();

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is before 1970-01-01T00:00:00.000+00:00, the first time the factory can use',
        );

        $factory->create();
    }

    public function testCreateThrowsWhenTheSystemTimeIsAfterTheLatestTime(): void
    {
        ReplacedFunctions::returns('microtime', 281474976710.656);
        $factory = new MastodonSnowflakeFactory();

        $this->expectException(TimeSourceFailure::class);
        $this->expectExceptionMessage(
            'The current time is after 10889-08-02T05:31:50.655+00:00, the last time the factory can use',
        );

        $factory->create();
    }

    public function testCreateThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('No random bytes');
        ReplacedFunctions::throws('random_bytes', $failure);
        $factory = new MastodonSnowflakeFactory();

        try {
            $factory->create();
            $this->fail('Expected the random source to fail');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }

        // A failure does not use a sequence value.
        ReplacedFunctions::returns('random_bytes', str_repeat('a', 16));
        $this->assertSame(
            self::sequenceBase(null, 'a', '0') + 5 & 0xffff,
            $factory->createFromDateTime(new DateTimeImmutable('@0'))->toInteger(),
        );
    }

    public function testCreateWithoutMicrotime(): void
    {
        ReplacedFunctions::remove('microtime');
        $factory = new MastodonSnowflakeFactory();

        // The factory was made when the function did not exist, so it does not
        // call it.
        ReplacedFunctions::replace('microtime', static fn (): never => throw new LogicException('Unexpected call'));

        $before = new DateTimeImmutable('-1 second');
        $dateTime = $factory->create()->getDateTime();
        $after = new DateTimeImmutable('+1 second');

        $this->assertGreaterThan($before, $dateTime);
        $this->assertLessThan($after, $dateTime);
    }

    /**
     * Returns the first two bytes, as an integer, of the hash a factory makes
     * for a table name, 16 random bytes that are all the same, and the decimal
     * digits of a timestamp moved left by 16 bits
     */
    private static function sequenceBase(?string $tableName, string $byte, string $timestamp): int
    {
        /** @var array{1: int} $base */
        $base = unpack('n', md5($tableName . str_repeat(bin2hex($byte), 16) . $timestamp, true));

        return $base[1];
    }
}
