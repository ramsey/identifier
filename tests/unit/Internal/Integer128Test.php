<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Internal;

use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\Integer128;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Test\Identifier\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

use function bin2hex;
use function hex2bin;
use function sprintf;
use function str_pad;
use function str_repeat;

use const PHP_INT_MAX;
use const STR_PAD_LEFT;

class Integer128Test extends TestCase
{
    private const string MAX = '340282366920938463463374607431768211455';

    /**
     * @param int<0, max> | numeric-string $integer
     */
    #[DataProvider('valuesProvider')]
    public function testToInteger(string $hexadecimal, int | string $integer): void
    {
        $bytes = (string) hex2bin($hexadecimal);

        $this->assertSame($integer, Integer128::toInteger($bytes));
        $this->assertSame($integer, Integer128::toIntegerWithGmp($bytes));
        $this->assertSame($integer, Integer128::toIntegerWithoutGmp($bytes));
    }

    /**
     * @param int<0, max> | numeric-string $integer
     */
    #[DataProvider('valuesProvider')]
    public function testFromDecimal(string $hexadecimal, int | string $integer): void
    {
        $this->assertSame($hexadecimal, bin2hex(Integer128::fromDecimal((string) $integer)));
        $this->assertSame($hexadecimal, bin2hex(Integer128::fromDecimalWithGmp((string) $integer)));
        $this->assertSame($hexadecimal, bin2hex(Integer128::fromDecimalWithoutGmp((string) $integer)));
    }

    /**
     * @return array<string, array{string, int<0, max> | numeric-string}>
     */
    public static function valuesProvider(): array
    {
        return [
            'zero' => ['00000000000000000000000000000000', 0],
            'one' => ['00000000000000000000000000000001', 1],
            'the largest value of 9 digits' => ['0000000000000000000000003b9ac9ff', 999999999],
            '10 to the power of 9' => ['0000000000000000000000003b9aca00', 1000000000],
            'the largest native integer' => ['00000000000000007fffffffffffffff', PHP_INT_MAX],
            'one more than the largest native integer' => ['00000000000000008000000000000000', '9223372036854775808'],
            'the largest value of 64 bits' => ['0000000000000000ffffffffffffffff', '18446744073709551615'],
            '2 to the power of 64' => ['00000000000000010000000000000000', '18446744073709551616'],
            '10 to the power of 27, less 1' => ['00000000033b2e3c9fd0803ce7ffffff', '999999999999999999999999999'],
            '10 to the power of 27' => ['00000000033b2e3c9fd0803ce8000000', '1000000000000000000000000000'],
            '10 to the power of 36, less 1' => [
                '00c097ce7bc90715b34b9f0fffffffff',
                '999999999999999999999999999999999999',
            ],
            '10 to the power of 36' => [
                '00c097ce7bc90715b34b9f1000000000',
                '1000000000000000000000000000000000000',
            ],
            'a value with zeros in the middle' => [
                '00c097ce7bc90715b34b9f1000000001',
                '1000000000000000000000000000000000001',
            ],
            'a ULID' => ['017f22e279b07cc398c4dc0c0c07398f', '1989357241971137676463954034883508623'],
            'one less than the largest value' => [
                'fffffffffffffffffffffffffffffffe',
                '340282366920938463463374607431768211454',
            ],
            'the largest value' => ['ffffffffffffffffffffffffffffffff', self::MAX],
        ];
    }

    public function testEachConversionMatchesBrickMathForEveryPowerOfTwoAndTen(): void
    {
        $values = [];

        for ($exponent = 0; $exponent < 128; $exponent++) {
            $values[] = BigInteger::of(2)->power($exponent);
            $values[] = BigInteger::of(2)->power($exponent)->minus(1);
            $values[] = BigInteger::of(2)->power($exponent)->plus(1);
        }

        for ($exponent = 0; $exponent < 39; $exponent++) {
            $values[] = BigInteger::of(10)->power($exponent);
            $values[] = BigInteger::of(10)->power($exponent)->minus(1);
            $values[] = BigInteger::of(10)->power($exponent)->plus(1);
        }

        foreach ($values as $value) {
            $this->assertConversionsMatch(str_pad($value->toBytes(false), 16, "\x00", STR_PAD_LEFT), $value);
        }
    }

    public function testEachConversionMatchesBrickMathForRandomValues(): void
    {
        $randomizer = new Randomizer(new Mt19937(128));

        for ($count = 0; $count < 5000; $count++) {
            // A random number of bytes, so that short values are as common as
            // long ones.
            $bytes = str_pad($randomizer->getBytes($randomizer->getInt(1, 16)), 16, "\x00", STR_PAD_LEFT);

            $this->assertConversionsMatch($bytes, BigInteger::fromBytes($bytes, false));
        }
    }

    /**
     * The conversion to decimal digits divides by 10^9 in rounds. Each value
     * here makes the quotient of one division in one round a value just below,
     * at, or just above 10^9.
     *
     * @param int<0, max> $bits
     * @param int<0, max> $digits
     */
    #[TestWith([96, 0])]
    #[TestWith([64, 9])]
    #[TestWith([32, 18])]
    #[TestWith([0, 27])]
    public function testEachConversionMatchesBrickMathWhereAQuotientIsNearTheDivisor(int $bits, int $digits): void
    {
        $scale = BigInteger::of(2)->power($bits)->multipliedBy(BigInteger::of(10)->power($digits));

        foreach ([999999998, 999999999, 1000000000, 1000000001, 1000000002] as $quotient) {
            foreach ([-1, 0, 1] as $difference) {
                $value = $scale->multipliedBy($quotient)->plus($difference);

                $this->assertConversionsMatch(str_pad($value->toBytes(false), 16, "\x00", STR_PAD_LEFT), $value);
            }
        }
    }

    /**
     * @param 'fromDecimal' | 'fromDecimalWithGmp' | 'fromDecimalWithoutGmp' $method
     */
    #[DataProvider('leadingZerosProvider')]
    public function testFromDecimalIgnoresZerosAtTheStart(string $method, string $value, string $hexadecimal): void
    {
        $this->assertSame($hexadecimal, bin2hex(Integer128::{$method}($value)));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function leadingZerosProvider(): iterable
    {
        $values = [
            'two zeros' => ['00', '00000000000000000000000000000000'],
            '50 zeros' => [str_repeat('0', 50), '00000000000000000000000000000000'],
            'zeros before a small value' => ['0007', '00000000000000000000000000000007'],
            '39 digits that begin with a zero' => [
                '034028236692093846346337460743176821145',
                '19999999999999999999999999999999',
            ],
            '50 zeros before the largest value' => [
                str_repeat('0', 50) . self::MAX,
                'ffffffffffffffffffffffffffffffff',
            ],
        ];

        foreach (['fromDecimal', 'fromDecimalWithGmp', 'fromDecimalWithoutGmp'] as $method) {
            foreach ($values as $name => [$value, $hexadecimal]) {
                yield $method . ' with ' . $name => [$method, $value, str_pad($hexadecimal, 32, '0', STR_PAD_LEFT)];
            }
        }
    }

    /**
     * @param 'fromDecimal' | 'fromDecimalWithGmp' | 'fromDecimalWithoutGmp' $method
     */
    #[DataProvider('notDecimalDigitsProvider')]
    public function testFromDecimalRefusesAValueThatIsNotDecimalDigits(string $method, string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid integer: "%s"', ReadableValue::ofString($value)));

        Integer128::{$method}($value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notDecimalDigitsProvider(): iterable
    {
        $values = [
            'an empty string' => '',
            'a minus sign' => '-1',
            'a plus sign' => '+1',
            'a decimal point' => '1.0',
            'an exponent' => '1e3',
            'a space at the start' => ' 1',
            'a newline at the end' => "1\n",
            'a null byte at the end' => "1\x00",
            'a hexadecimal prefix' => '0x1f',
            'letters' => 'foobar',
            '40 characters that are not digits' => str_repeat('f', 40),
        ];

        foreach (['fromDecimal', 'fromDecimalWithGmp', 'fromDecimalWithoutGmp'] as $method) {
            foreach ($values as $name => $value) {
                yield $method . ' with ' . $name => [$method, $value];
            }
        }
    }

    /**
     * @param 'fromDecimal' | 'fromDecimalWithGmp' | 'fromDecimalWithoutGmp' $method
     */
    #[DataProvider('tooLargeProvider')]
    public function testFromDecimalRefusesAnIntegerGreaterThan128Bits(string $method, string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            sprintf('The integer must not be greater than %s; received %s', self::MAX, $value),
        );

        Integer128::{$method}($value);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tooLargeProvider(): iterable
    {
        $values = [
            'one more than the largest value' => '340282366920938463463374607431768211456',
            'the largest value of 39 digits' => str_repeat('9', 39),
            'the smallest value of 40 digits' => '1' . str_repeat('0', 39),
            'zeros before a value of 40 digits' => '00' . str_repeat('9', 40),
            '1,000 digits' => str_repeat('9', 1000),
        ];

        foreach (['fromDecimal', 'fromDecimalWithGmp', 'fromDecimalWithoutGmp'] as $method) {
            foreach ($values as $name => $value) {
                yield $method . ' with ' . $name => [$method, $value];
            }
        }
    }

    /**
     * @param 'toInteger' | 'toIntegerWithGmp' | 'toIntegerWithoutGmp' $method
     */
    #[DataProvider('not16BytesProvider')]
    public function testToIntegerRefusesAValueThatIsNot16Bytes(string $method, string $bytes): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The value must be a 16-byte octet string');

        Integer128::{$method}($bytes);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function not16BytesProvider(): iterable
    {
        $values = [
            'an empty string' => '',
            '15 bytes' => str_repeat("\x00", 15),
            '17 bytes' => str_repeat("\x00", 17),
            '32 hexadecimal characters' => 'ffffffffffffffffffffffffffffffff',
        ];

        foreach (['toInteger', 'toIntegerWithGmp', 'toIntegerWithoutGmp'] as $method) {
            foreach ($values as $name => $value) {
                yield $method . ' with ' . $name => [$method, $value];
            }
        }
    }

    private function assertConversionsMatch(string $bytes, BigInteger $value): void
    {
        $decimal = $value->toBase(10);
        $integer = $value->isLessThanOrEqualTo(PHP_INT_MAX) ? $value->toInt() : $decimal;
        $message = sprintf('For the integer %s', $decimal);

        $this->assertSame($integer, Integer128::toIntegerWithGmp($bytes), $message);
        $this->assertSame($integer, Integer128::toIntegerWithoutGmp($bytes), $message);
        $this->assertSame($bytes, Integer128::fromDecimalWithGmp($decimal), $message);
        $this->assertSame($bytes, Integer128::fromDecimalWithoutGmp($decimal), $message);
    }
}
