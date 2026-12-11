<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Snowflake\Internal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Snowflake\Internal\Integer64;
use Ramsey\Test\Identifier\TestCase;

use function mt_rand;
use function mt_srand;
use function sprintf;

use const PHP_INT_MAX;
use const PHP_INT_MIN;

class Integer64Test extends TestCase
{
    #[TestWith(['0', 0])]
    #[TestWith(['1', 1])]
    #[TestWith(['9', 9])]
    #[TestWith(['10', 10])]
    #[TestWith(['999999999999999999', 999999999999999999])]
    #[TestWith(['1000000000000000000', 1000000000000000000])]
    #[TestWith(['9223372036854775806', PHP_INT_MAX - 1])]
    #[TestWith(['9223372036854775807', PHP_INT_MAX])]
    #[TestWith(['9223372036854775808', PHP_INT_MIN])]
    #[TestWith(['9223372036854775809', PHP_INT_MIN + 1])]
    #[TestWith(['9223372036854775899', PHP_INT_MIN + 91])]
    #[TestWith(['9223372036854775900', PHP_INT_MIN + 92])]
    #[TestWith(['9999999999999999999', -8446744073709551617])]
    #[TestWith(['10000000000000000000', -8446744073709551616])]
    #[TestWith(['18446744073709551599', -17])]
    #[TestWith(['18446744073709551600', -16])]
    #[TestWith(['18446744073709551614', -2])]
    #[TestWith(['18446744073709551615', -1])]
    public function testFromDecimalReturnsThe64BitsOfTheValue(string $value, int $expected): void
    {
        $this->assertSame($expected, Integer64::fromDecimal($value));
    }

    #[TestWith([''])]
    #[TestWith(['00'])]
    #[TestWith(['01'])]
    #[TestWith(['0123'])]
    #[TestWith(['09223372036854775807'])]
    #[TestWith(['018446744073709551615'])]
    #[TestWith(['00000000000000000000'])]
    #[TestWith(['18446744073709551616'])]
    #[TestWith(['18446744073709551700'])]
    #[TestWith(['20000000000000000000'])]
    #[TestWith(['99999999999999999999'])]
    #[TestWith(['100000000000000000000'])]
    #[TestWith(['184467440737095516150'])]
    #[TestWith(['-1'])]
    #[TestWith(['-0'])]
    #[TestWith(['+1'])]
    #[TestWith([' 1'])]
    #[TestWith(['1 '])]
    #[TestWith(["1\n"])]
    #[TestWith(['1.0'])]
    #[TestWith(['1e3'])]
    #[TestWith(['0x1f'])]
    #[TestWith(['1844674407370955161a'])]
    #[TestWith(['a8446744073709551615'])]
    #[TestWith(['١٢٣'])]
    public function testFromDecimalReturnsNullForAValueThatIsNotAnUnsigned64BitInteger(string $value): void
    {
        $this->assertNull(Integer64::fromDecimal($value));
    }

    #[DataProvider('randomBitsProvider')]
    public function testFromDecimalReadsWhatSprintfWrites(int $bits): void
    {
        $this->assertSame($bits, Integer64::fromDecimal(sprintf('%u', $bits)));
    }

    /**
     * @return list<array{int}>
     */
    public static function randomBitsProvider(): array
    {
        mt_srand(64);
        $cases = [];

        for ($i = 0; $i < 500; $i++) {
            // Every length of value, on both sides of PHP_INT_MAX.
            $cases[] = [mt_rand() << 32 | mt_rand() >> $i % 63];
            $cases[] = [(mt_rand() << 32 | mt_rand()) >> $i % 63];
            $cases[] = [PHP_INT_MIN | mt_rand() << 32 | mt_rand()];
        }

        return $cases;
    }
}
