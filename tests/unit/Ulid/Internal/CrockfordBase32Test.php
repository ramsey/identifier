<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Ulid\Internal;

use Brick\Math\BigInteger;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Ulid\Internal\CrockfordBase32;
use Ramsey\Test\Identifier\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

use function bin2hex;
use function hex2bin;
use function pack;
use function sprintf;
use function str_pad;
use function str_repeat;
use function strtolower;
use function strtr;

use const PHP_INT_MAX;
use const PHP_INT_MIN;
use const STR_PAD_LEFT;

class CrockfordBase32Test extends TestCase
{
    private const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    #[DataProvider('valuesProvider')]
    public function testEncode(string $hexadecimal, string $ulid): void
    {
        $bytes = (string) hex2bin($hexadecimal);

        $this->assertSame($ulid, CrockfordBase32::encode($bytes));
        $this->assertSame($ulid, CrockfordBase32::encodeWithGmp($bytes));
        $this->assertSame($ulid, CrockfordBase32::encodeWithoutGmp($bytes));
    }

    #[DataProvider('integersProvider')]
    public function testEncodeIntegers(int $high, int $low, string $ulid): void
    {
        $this->assertSame($ulid, CrockfordBase32::encodeIntegers($high, $low));
        $this->assertSame($ulid, CrockfordBase32::encode(pack('JJ', $high, $low)));
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function integersProvider(): array
    {
        return [
            'the nil value' => [0, 0, '00000000000000000000000000'],
            'every bit set but the first' => [PHP_INT_MAX, -1, '3ZZZZZZZZZZZZZZZZZZZZZZZZZ'],
            'all 128 bits set' => [-1, -1, '7ZZZZZZZZZZZZZZZZZZZZZZZZZ'],
            'a timestamp and a counter' => [
                0x018bcfe5687b074b,
                0x0123456789abcdef,
                '01HF7YAT3V0X5G28T5CY4TQKFF',
            ],
            'the lowest bit of the first 64 and the highest of the last' => [
                1,
                PHP_INT_MIN,
                '0000000000000R000000000000',
            ],
        ];
    }

    #[DataProvider('valuesProvider')]
    public function testDecode(string $hexadecimal, string $ulid): void
    {
        $this->assertSame($hexadecimal, bin2hex((string) CrockfordBase32::decode($ulid)));
        $this->assertSame($hexadecimal, bin2hex((string) CrockfordBase32::decodeWithGmp($ulid)));
        $this->assertSame($hexadecimal, bin2hex((string) CrockfordBase32::decodeWithoutGmp($ulid)));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function valuesProvider(): array
    {
        return [
            'the nil value' => ['00000000000000000000000000000000', '00000000000000000000000000'],
            'one' => ['00000000000000000000000000000001', '00000000000000000000000001'],
            'the largest digit' => ['0000000000000000000000000000001f', '0000000000000000000000000Z'],
            'the largest value of the last 64 bits' => [
                '0000000000000000ffffffffffffffff',
                '0000000000000FZZZZZZZZZZZZ',
            ],
            'the smallest value of the first 64 bits' => [
                '00000000000000010000000000000000',
                '0000000000000G000000000000',
            ],
            'a ULID' => ['017f22e279b07cc398c4dc0c0c07398f', '01FWHE4YDGFK1SHH6W1G60EECF'],
            'a ULID with every letter of the alphabet' => [
                '0110c8531d0952d8d73e1194e95b5f19',
                '0123456789ABCDEFGHJKMNPQRS',
            ],
            'the largest value with a first character of 3' => [
                '7fffffffffffffffffffffffffffffff',
                '3ZZZZZZZZZZZZZZZZZZZZZZZZZ',
            ],
            'the smallest value with a first character of 4' => [
                '80000000000000000000000000000000',
                '40000000000000000000000000',
            ],
            'the max value' => ['ffffffffffffffffffffffffffffffff', '7ZZZZZZZZZZZZZZZZZZZZZZZZZ'],
        ];
    }

    public function testEachConversionMatchesBrickMathForEveryBit(): void
    {
        for ($exponent = 0; $exponent < 128; $exponent++) {
            $value = BigInteger::of(2)->power($exponent);

            $this->assertConversionsMatch($value);
            $this->assertConversionsMatch($value->minus(1));
        }
    }

    public function testEachConversionMatchesBrickMathForRandomValues(): void
    {
        $randomizer = new Randomizer(new Mt19937(32));

        for ($count = 0; $count < 5000; $count++) {
            // A random number of bytes, so that short values are as common as
            // long ones.
            $bytes = $randomizer->getBytes($randomizer->getInt(1, 16));

            $this->assertConversionsMatch(BigInteger::fromBytes($bytes, false));
        }
    }

    /**
     * @param 'decode' | 'decodeWithGmp' | 'decodeWithoutGmp' $method
     */
    #[DataProvider('otherWaysToWriteAUlidProvider')]
    public function testDecodeReadsLowercaseAndTheLettersILAndO(string $method, string $ulid, string $hexadecimal): void
    {
        $this->assertSame($hexadecimal, bin2hex((string) CrockfordBase32::{$method}($ulid)));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function otherWaysToWriteAUlidProvider(): iterable
    {
        $values = [
            'lowercase' => ['01fwhe4ydgfk1shh6w1g60eecf', '017f22e279b07cc398c4dc0c0c07398f'],
            'mixed case' => ['01FwHe4yDgFk1sHh6w1g60eEcF', '017f22e279b07cc398c4dc0c0c07398f'],
            'the letters I, L, and O' => ['OIFWHE4YDGFKLSHH6WIG6OEECF', '017f22e279b07cc398c4dc0c0c07398f'],
            'the letters i, l, and o' => ['oifwhe4ydgfklshh6wig6oeecf', '017f22e279b07cc398c4dc0c0c07398f'],
            'the nil value as the letter O' => [str_repeat('O', 26), '00000000000000000000000000000000'],
            'the max value in lowercase' => ['7zzzzzzzzzzzzzzzzzzzzzzzzz', 'ffffffffffffffffffffffffffffffff'],
            'a first character of L' => ['L' . str_repeat('0', 25), '20000000000000000000000000000000'],
        ];

        foreach (['decode', 'decodeWithGmp', 'decodeWithoutGmp'] as $method) {
            foreach ($values as $name => [$ulid, $hexadecimal]) {
                yield $method . ' with ' . $name => [$method, $ulid, $hexadecimal];
            }
        }
    }

    /**
     * @param 'decode' | 'decodeWithGmp' | 'decodeWithoutGmp' $method
     */
    #[DataProvider('notAUlidStringProvider')]
    public function testDecodeReturnsNullForAValueThatIsNotAUlidString(string $method, string $value): void
    {
        $this->assertNull(CrockfordBase32::{$method}($value));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notAUlidStringProvider(): iterable
    {
        $values = [
            'an empty string' => '',
            '25 characters' => str_repeat('0', 25),
            '27 characters' => str_repeat('0', 27),
            '16 bytes' => str_repeat("\x00", 16),
            '26 null bytes' => str_repeat("\x00", 26),
            '32 hexadecimal characters' => str_repeat('0', 32),
            'a first character of 8' => '8' . str_repeat('0', 25),
            'a first character of Z' => str_repeat('Z', 26),
            'the letter U at the start' => 'U' . str_repeat('0', 25),
            'the letter U at the end' => str_repeat('0', 25) . 'U',
            'the letter u at the end' => str_repeat('0', 25) . 'u',
            'a hyphen' => str_repeat('0', 13) . '-' . str_repeat('0', 12),
            'a plus sign at the start' => '+' . str_repeat('0', 25),
            'a space at the end' => str_repeat('0', 25) . ' ',
            'a newline at the end' => str_repeat('0', 25) . "\n",
            'a character of two bytes' => str_repeat('0', 24) . "\u{e9}",
        ];

        foreach (['decode', 'decodeWithGmp', 'decodeWithoutGmp'] as $method) {
            foreach ($values as $name => $value) {
                yield $method . ' with ' . $name => [$method, $value];
            }
        }
    }

    /**
     * @param 'encode' | 'encodeWithGmp' | 'encodeWithoutGmp' $method
     */
    #[DataProvider('not16BytesProvider')]
    public function testEncodeRefusesAValueThatIsNot16Bytes(string $method, string $bytes): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The value must be a 16-byte octet string');

        CrockfordBase32::{$method}($bytes);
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
            '26 characters' => str_repeat('0', 26),
        ];

        foreach (['encode', 'encodeWithGmp', 'encodeWithoutGmp'] as $method) {
            foreach ($values as $name => $value) {
                yield $method . ' with ' . $name => [$method, $value];
            }
        }
    }

    private function assertConversionsMatch(BigInteger $value): void
    {
        $bytes = str_pad($value->toBytes(false), 16, "\x00", STR_PAD_LEFT);
        $ulid = sprintf('%026s', $value->toArbitraryBase(self::ALPHABET));
        $message = sprintf('For the ULID %s', $ulid);

        $this->assertSame($ulid, CrockfordBase32::encodeWithGmp($bytes), $message);
        $this->assertSame($ulid, CrockfordBase32::encodeWithoutGmp($bytes), $message);

        $strings = [$ulid, strtolower($ulid), strtr($ulid, '10', 'LO'), strtr(strtolower($ulid), '10', 'io')];

        foreach ($strings as $string) {
            $this->assertSame($bytes, CrockfordBase32::decodeWithGmp($string), $message);
            $this->assertSame($bytes, CrockfordBase32::decodeWithoutGmp($string), $message);
        }
    }
}
