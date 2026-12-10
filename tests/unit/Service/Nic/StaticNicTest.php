<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Service\Nic;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Ramsey\Test\Identifier\TestCase;

class StaticNicTest extends TestCase
{
    /**
     * @param int<0, 281474976710655> | non-empty-string $staticAddress
     */
    #[DataProvider('addressProvider')]
    public function testAddress(int | string $staticAddress, string $expected): void
    {
        $nic = new StaticNic($staticAddress);

        $this->assertSame($expected, $nic->address());
    }

    /**
     * @return list<array{staticAddress: int<0, 281474976710655> | non-empty-string, expected: string}>
     */
    public static function addressProvider(): array
    {
        return [
            [
                'staticAddress' => 0,
                'expected' => '010000000000',
            ],
            [
                'staticAddress' => 'ffffffffffff',
                'expected' => 'ffffffffffff',
            ],
            [
                'staticAddress' => 'ffff',
                'expected' => '01000000ffff',
            ],
            [
                'staticAddress' => 0xffff,
                'expected' => '01000000ffff',
            ],
            [
                'staticAddress' => 0x7fff0000,
                'expected' => '01007fff0000',
            ],
            [
                'staticAddress' => '000000000000',
                'expected' => '010000000000',
            ],
            [
                'staticAddress' => '010000000000',
                'expected' => '010000000000',
            ],
            [
                'staticAddress' => '020000000000',
                'expected' => '030000000000',
            ],
            [
                'staticAddress' => '030000000000',
                'expected' => '030000000000',
            ],
            [
                'staticAddress' => '040000000000',
                'expected' => '050000000000',
            ],
            [
                'staticAddress' => '050000000000',
                'expected' => '050000000000',
            ],
            [
                'staticAddress' => '060000000000',
                'expected' => '070000000000',
            ],
            [
                'staticAddress' => '070000000000',
                'expected' => '070000000000',
            ],
            [
                'staticAddress' => '080000000000',
                'expected' => '090000000000',
            ],
            [
                'staticAddress' => '090000000000',
                'expected' => '090000000000',
            ],
            [
                'staticAddress' => '0a0000000000',
                'expected' => '0b0000000000',
            ],
            [
                'staticAddress' => '0b0000000000',
                'expected' => '0b0000000000',
            ],
            [
                'staticAddress' => '0c0000000000',
                'expected' => '0d0000000000',
            ],
            [
                'staticAddress' => '0d0000000000',
                'expected' => '0d0000000000',
            ],
            [
                'staticAddress' => '0e0000000000',
                'expected' => '0f0000000000',
            ],
            [
                'staticAddress' => '0f0000000000',
                'expected' => '0f0000000000',
            ],
            [
                'staticAddress' => '3c1239b4f540',
                'expected' => '3d1239b4f540',
            ],
            [
                'staticAddress' => 0x7fffffff,
                'expected' => '01007fffffff',
            ],
        ];
    }

    /**
     * @param non-empty-string $staticAddress
     */
    #[DataProvider('secondDigitProvider')]
    public function testAddressSetsTheLowestBitOfTheSecondDigit(string $staticAddress, string $expected): void
    {
        $this->assertSame($expected, (new StaticNic($staticAddress))->address());
    }

    /**
     * @return array<string, array{non-empty-string, string}>
     */
    public static function secondDigitProvider(): array
    {
        $digits = [
            '0' => '1', '1' => '1', '2' => '3', '3' => '3', '4' => '5', '5' => '5', '6' => '7', '7' => '7',
            '8' => '9', '9' => '9', 'a' => 'b', 'b' => 'b', 'c' => 'd', 'd' => 'd', 'e' => 'f', 'f' => 'f',
            'A' => 'b', 'B' => 'b', 'C' => 'd', 'D' => 'd', 'E' => 'f', 'F' => 'f',
        ];

        $addresses = [];

        foreach ($digits as $digit => $expected) {
            $digit = (string) $digit;

            $addresses['12 digits with a second digit of ' . $digit] = [
                '2' . $digit . '23456789ab',
                '2' . $expected . '23456789ab',
            ];

            // The digit is the second one once the address is padded to 12.
            $addresses['11 digits with a first digit of ' . $digit] = [
                $digit . '23456789ab',
                '0' . $expected . '23456789ab',
            ];
        }

        return $addresses;
    }

    /**
     * @param non-empty-string $staticAddress
     */
    #[TestWith(['FFFFFFFFFFFF', 'ffffffffffff'])]
    #[TestWith(['ABCDEF012345', 'abcdef012345'])]
    #[TestWith(['AaBbCcDdEeFf', 'abbbccddeeff'])]
    #[TestWith(['0A1B2C3D4E5F', '0b1b2c3d4e5f'])]
    #[TestWith(['FFFF', '01000000ffff'])]
    #[TestWith(['ABCDEF', '010000abcdef'])]
    #[TestWith(['A0B1C2D3E4F', '0b0b1c2d3e4f'])]
    public function testAddressIsLowerCaseForUpperCaseInput(string $staticAddress, string $expected): void
    {
        $this->assertSame($expected, (new StaticNic($staticAddress))->address());
    }

    /**
     * @param non-empty-string $staticAddress
     */
    #[TestWith(['0', '010000000000'])]
    #[TestWith(['f', '01000000000f'])]
    #[TestWith(['1f', '01000000001f'])]
    #[TestWith(['abc', '010000000abc'])]
    #[TestWith(['123456789a', '01123456789a'])]
    #[TestWith(['23456789abc', '033456789abc'])]
    #[TestWith(['c23456789abc', 'c33456789abc'])]
    public function testAddressPadsShortInputWithZeros(string $staticAddress, string $expected): void
    {
        $this->assertSame($expected, (new StaticNic($staticAddress))->address());
    }

    /**
     * @param int<0, 281474976710655> $staticAddress
     */
    #[TestWith([1, '010000000001'])]
    #[TestWith([0x0a0000000000, '0b0000000000'])]
    #[TestWith([0xabcdef012345, 'abcdef012345'])]
    #[TestWith([0xfeffffffffff, 'ffffffffffff'])]
    #[TestWith([0x00ffffffffff, '01ffffffffff'])]
    public function testAddressFromAnIntegerIsLowerCaseAndPaddedWithZeros(int $staticAddress, string $expected): void
    {
        $this->assertSame($expected, (new StaticNic($staticAddress))->address());
    }

    public function testGetAddress(): void
    {
        $nic1 = new StaticNic(0xffff0000);
        $nic2 = new StaticNic(0x3c1239b4f540);
        $nic3 = new StaticNic(281474976710655);

        $this->assertSame('0100ffff0000', $nic1->address());
        $this->assertSame('3d1239b4f540', $nic2->address());
        $this->assertSame('ffffffffffff', $nic3->address());
    }

    /**
     * @param int<0, 281474976710655> | non-empty-string $value
     */
    #[DataProvider('invalidAddressProvider')]
    public function testGetAddressThrowsException(int | string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The NIC address must be a positive 48-bit integer or hexadecimal string');

        new StaticNic($value);
    }

    /**
     * @return list<array{value: int | string}>
     */
    public static function invalidAddressProvider(): array
    {
        return [
            [
                'value' => 'foobar',
            ],
            [
                'value' => 'fffffffffffff',
            ],
            [
                'value' => '',
            ],
            [
                'value' => -1,
            ],
            [
                'value' => 0x1000000000000,
            ],
            [
                'value' => 'FFFFFFFFFFFFF',
            ],
            [
                'value' => '0x12',
            ],
            [
                'value' => ' 12',
            ],
            [
                'value' => "12\n",
            ],
            [
                'value' => '-1',
            ],
            [
                'value' => '12345678901g',
            ],
        ];
    }
}
