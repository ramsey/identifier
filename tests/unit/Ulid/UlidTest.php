<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Ulid;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Ulid\MaxUlid;
use Ramsey\Identifier\Ulid\NilUlid;
use Ramsey\Identifier\Ulid\Ulid;
use Ramsey\Identifier\Uuid\MicrosoftGuid;
use Ramsey\Identifier\Uuid\NonstandardUuid;
use Ramsey\Identifier\Uuid\UuidV7;
use Ramsey\Test\Identifier\TestCase;

use function hex2bin;
use function json_encode;
use function serialize;
use function sprintf;
use function strlen;
use function unserialize;

class UlidTest extends TestCase
{
    use UlidComparisonTests;

    private const string ULID_STRING = '01FWHE4YDGFK1SHH6W1G60EECF';
    private const string ULID_HEX = '017f22e279b07cc398c4dc0c0c07398f';
    private const string ULID_BYTES = "\x01\x7f\x22\xe2\x79\xb0\x7c\xc3\x98\xc4\xdc\x0c\x0c\x07\x39\x8f";

    private Ulid $ulidWithString;
    private Ulid $ulidWithHex;
    private Ulid $ulidWithBytes;

    protected function setUp(): void
    {
        $this->ulidWithString = new Ulid(self::ULID_STRING);
        $this->ulidWithHex = new Ulid(self::ULID_HEX);
        $this->ulidWithBytes = new Ulid(self::ULID_BYTES);
    }

    /**
     * @param non-empty-string $value
     */
    #[DataProvider('invalidUlidsProvider')]
    public function testConstructorThrowsExceptionForInvalidUlid(string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid ULID: "%s"', ReadableValue::ofString($value)));

        new Ulid($value);
    }

    /**
     * @return list<array{value: string, messageValue?: string}>
     */
    public static function invalidUlidsProvider(): array
    {
        return [
            ['value' => ''],

            // This is 25 characters:
            ['value' => '0000000000000000000000000'],

            // This is 31 characters:
            ['value' => '0000000000000000000000000000000'],

            // This is 15 bytes:
            ['value' => "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"],

            // These contain invalid characters:
            ['value' => '00000000-0000-0000-0000-000000000000'],
            ['value' => '0000000000000000000000000000000g'],
            ['value' => '7ZZZZZZILOUZZZZZZZZZZZZZZZ'],

            // Out-of-bounds ULIDs:
            ['value' => '8ZZZZZZZZZZZZZZZZZZZZZZZZZ'],
            ['value' => '80000000000000000000000000'],
        ];
    }

    public function testSerializeForString(): void
    {
        $expected =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:26:"01FWHE4YDGFK1SHH6W1G60EECF";}';
        $serialized = serialize($this->ulidWithString);

        $this->assertSame($expected, $serialized);
    }

    public function testSerializeForStringWithExcludedCharacters(): void
    {
        $expected =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:26:"7Z1Z1Z1Z1Z1Z0Z0Z0ZZZZZZZZZ";}';

        $ulid = new Ulid('7Z1ZIZiZLZlZ0ZOZoZZZZZZZZZ');
        $serialized = serialize($ulid);

        $this->assertSame($expected, $serialized);
    }

    public function testSerializeForHex(): void
    {
        $expected =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:32:"017f22e279b07cc398c4dc0c0c07398f";}';
        $serialized = serialize($this->ulidWithHex);

        $this->assertSame($expected, $serialized);
    }

    public function testSerializeForBytes(): void
    {
        $expected =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:16:'
            . "\"\x01\x7f\x22\xe2\x79\xb0\x7c\xc3\x98\xc4\xdc\x0c\x0c\x07\x39\x8f\";}";
        $serialized = serialize($this->ulidWithBytes);

        $this->assertSame($expected, $serialized);
    }

    public function testCastsToString(): void
    {
        $this->assertSame(self::ULID_STRING, (string) $this->ulidWithString);
        $this->assertSame(self::ULID_STRING, (string) $this->ulidWithHex);
        $this->assertSame(self::ULID_STRING, (string) $this->ulidWithBytes);
    }

    public function testUnserializeForString(): void
    {
        $serialized =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:26:"01FWHE4YDGFK1SHH6W1G60EECF";}';
        $ulid = unserialize($serialized);

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame(self::ULID_STRING, (string) $ulid);
    }

    public function testUnserializeForHex(): void
    {
        $serialized =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:32:"017f22e279b07cc398c4dc0c0c07398f";}';
        $ulid = unserialize($serialized);

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame(self::ULID_STRING, (string) $ulid);
    }

    public function testUnserializeForBytes(): void
    {
        $serialized =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:16:'
            . "\"\x01\x7f\x22\xe2\x79\xb0\x7c\xc3\x98\xc4\xdc\x0c\x0c\x07\x39\x8f\";}";
        $ulid = unserialize($serialized);

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame(self::ULID_STRING, (string) $ulid);
    }

    public function testUnserializeFailsWhenUlidIsAnEmptyString(): void
    {
        $serialized = 'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:0:"";}';

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid ULID: ""');

        unserialize($serialized);
    }

    #[TestWith(['a:0:{}'], 'an array')]
    #[TestWith(['i:1;'], 'an integer')]
    #[TestWith(['N;'], 'null')]
    public function testUnserializeFailsWhenUlidIsNotAString(string $value): void
    {
        $serialized = sprintf(
            'O:%d:"%s":1:{s:4:"ulid";%s}',
            strlen(Ulid::class),
            Ulid::class,
            $value,
        );

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The serialized data must have a string value for "ulid"');

        unserialize($serialized);
    }

    public function testUnserializeFailsWhenUlidIsMissing(): void
    {
        $serialized = sprintf('O:%d:"%s":0:{}', strlen(Ulid::class), Ulid::class);

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The serialized data must have a string value for "ulid"');

        unserialize($serialized);
    }

    public function testUnserializeFailsForInvalidUlid(): void
    {
        $serialized =
            'O:27:"Ramsey\\Identifier\\Ulid\\Ulid":1:{s:4:"ulid";s:26:"7ZZZZZZILOUZZZZZZZZZZZZZZZ";}';

        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid ULID: "7ZZZZZZILOUZZZZZZZZZZZZZZZ"');

        unserialize($serialized);
    }

    /**
     * @return array<string, Ulid>
     */
    protected static function comparisonSubjects(): array
    {
        return [
            'from a string' => new Ulid(self::ULID_STRING),
            'from a hexadecimal string' => new Ulid(self::ULID_HEX),
            'from bytes' => new Ulid(self::ULID_BYTES),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected static function equalValues(): array
    {
        return [
            'a string with the substitute letters' => 'oiFWHE4YDGFKlSHH6W1G6OEECF',
            'a string with the substitute letters in uppercase' => 'OIFWHE4YDGFKLSHH6W1G6OEECF',
        ];
    }

    /**
     * @return array<string, Ulid | NilUlid | string>
     */
    protected static function lesserValues(): array
    {
        return [
            'a lesser Ulid' => new Ulid('00000000000000000000000001'),
            'the NilUlid' => new NilUlid(),
            'a lesser ULID string' => '01FWHE4YDGFK1SHH6W1G60EECE',
        ];
    }

    /**
     * @return array<string, Ulid | MaxUlid | string>
     */
    protected static function greaterValues(): array
    {
        return [
            'a greater Ulid' => new Ulid('7ZZZZZZZZZZZZZZZZZZZZZZZZY'),
            'the MaxUlid' => new MaxUlid(),
            'a greater ULID string' => '01FWHE4YDGFK1SHH6W1G60EECG',
            'a greater ULID string in lowercase' => '7zzzzzzzzzzzzzzzzzzzzzzzzz',
        ];
    }

    public function testUlidsFromBytesThatLookLikeNumbersAreNotEqual(): void
    {
        $first = new Ulid('0000000000000010');
        $second = new Ulid('00000000000001e1');

        $this->assertLessThan(0, $first->compareTo($second));
        $this->assertGreaterThan(0, $second->compareTo($first));
        $this->assertFalse($first->equals($second));
        $this->assertFalse($second->equals($first));
    }

    public function testJsonSerialize(): void
    {
        $this->assertSame('"' . self::ULID_STRING . '"', json_encode($this->ulidWithString));
        $this->assertSame('"' . self::ULID_STRING . '"', json_encode($this->ulidWithHex));
        $this->assertSame('"' . self::ULID_STRING . '"', json_encode($this->ulidWithBytes));
    }

    public function testToString(): void
    {
        $this->assertSame(self::ULID_STRING, $this->ulidWithString->toString());
        $this->assertSame(self::ULID_STRING, $this->ulidWithHex->toString());
        $this->assertSame(self::ULID_STRING, $this->ulidWithBytes->toString());
    }

    public function testToBytes(): void
    {
        $this->assertSame(self::ULID_BYTES, $this->ulidWithString->toBytes());
        $this->assertSame(self::ULID_BYTES, $this->ulidWithHex->toBytes());
        $this->assertSame(self::ULID_BYTES, $this->ulidWithBytes->toBytes());
    }

    public function testGetSortKey(): void
    {
        $this->assertSame(self::ULID_BYTES, $this->ulidWithString->getSortKey());
        $this->assertSame(self::ULID_BYTES, $this->ulidWithHex->getSortKey());
        $this->assertSame(self::ULID_BYTES, $this->ulidWithBytes->getSortKey());
    }

    public function testToHexadecimal(): void
    {
        $this->assertSame(self::ULID_HEX, $this->ulidWithString->toHexadecimal());
        $this->assertSame(self::ULID_HEX, $this->ulidWithHex->toHexadecimal());
        $this->assertSame(self::ULID_HEX, $this->ulidWithBytes->toHexadecimal());
    }

    public function testToInteger(): void
    {
        $int = '1989357241971137676463954034883508623';

        $this->assertSame($int, $this->ulidWithString->toInteger());
        $this->assertSame($int, $this->ulidWithHex->toInteger());
        $this->assertSame($int, $this->ulidWithBytes->toInteger());
    }

    /**
     * @param non-empty-string $value
     */
    #[DataProvider('valuesForUppercaseConversionTestProvider')]
    public function testUppercaseConversion(string $value, string $expected): void
    {
        $ulid = new Ulid($value);

        $this->assertTrue($ulid->equals($expected));
        $this->assertSame($expected, $ulid->toString());
    }

    /**
     * @return list<array{value: string, expected: string}>
     */
    public static function valuesForUppercaseConversionTestProvider(): array
    {
        return [
            [
                'value' => '01fwhe4ydgfk1shh6w1g60eecf',
                'expected' => '01FWHE4YDGFK1SHH6W1G60EECF',
            ],
            [
                'value' => '017f22e279b07cc398c4dc0c0c07398f',
                'expected' => '01FWHE4YDGFK1SHH6W1G60EECF',
            ],
            [
                'value' => "\x01\x7f\x22\xe2\x79\xb0\x7c\xc3\x98\xc4\xdc\x0c\x0c\x07\x39\x8f",
                'expected' => '01FWHE4YDGFK1SHH6W1G60EECF',
            ],
        ];
    }

    public function testGetDateTimeFromStringUlid(): void
    {
        $dateTime = $this->ulidWithString->getDateTime();

        $this->assertSame('2022-02-22T19:22:22+00:00', $dateTime->format('c'));
    }

    public function testGetDateTimeFromHexUlid(): void
    {
        $dateTime = $this->ulidWithHex->getDateTime();

        $this->assertSame('2022-02-22T19:22:22+00:00', $dateTime->format('c'));
    }

    public function testGetDateTimeFromBytesUlid(): void
    {
        $dateTime = $this->ulidWithBytes->getDateTime();

        $this->assertSame('2022-02-22T19:22:22+00:00', $dateTime->format('c'));
    }

    /**
     * @param non-empty-string $hexadecimal
     */
    #[TestWith(['00000000000000000000000000000000', '1970-01-01 00:00:00.000000'])]
    #[TestWith(['00000000000100000000000000000000', '1970-01-01 00:00:00.001000'])]
    #[TestWith(['0000000003e7ffffffffffffffffffff', '1970-01-01 00:00:00.999000'])]
    #[TestWith(['018375b4e28600000000000000000000', '2022-09-25 17:32:12.294000'])]
    #[TestWith(['7fffffffffff00000000000000000000', '6429-10-17 02:45:55.327000'])]
    #[TestWith(['80000000000000000000000000000000', '6429-10-17 02:45:55.328000'])]
    #[TestWith(['ffffffffffff00000000000000000000', '10889-08-02 05:31:50.655000'])]
    public function testGetDateTimeReadsTheFirst48BitsAsMilliseconds(string $hexadecimal, string $expected): void
    {
        /** @var non-empty-string $bytes */
        $bytes = hex2bin($hexadecimal);

        $this->assertSame($expected, (new Ulid($hexadecimal))->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame($expected, (new Ulid($bytes))->getDateTime()->format('Y-m-d H:i:s.u'));
        $this->assertSame('+00:00', (new Ulid($bytes))->getDateTime()->getTimezone()->getName());
    }

    /**
     * @param non-empty-string $value
     * @param 'toBytes' | 'toHexadecimal' | 'toString' $method
     */
    #[TestWith([self::ULID_STRING, 'toBytes'])]
    #[TestWith([self::ULID_STRING, 'toHexadecimal'])]
    #[TestWith([self::ULID_STRING, 'toString'])]
    #[TestWith([self::ULID_HEX, 'toBytes'])]
    #[TestWith([self::ULID_HEX, 'toHexadecimal'])]
    #[TestWith([self::ULID_HEX, 'toString'])]
    #[TestWith([self::ULID_BYTES, 'toHexadecimal'])]
    #[TestWith([self::ULID_BYTES, 'toString'])]
    public function testKeepsAFormOnceItIsConverted(string $value, string $method): void
    {
        $ulid = new Ulid($value);
        $other = new Ulid($value);

        $this->assertEquals($other, $ulid);

        $converted = $ulid->{$method}();

        // An object that keeps a form is no longer loosely equal to one that
        // has not converted it yet. The two still have the same value.
        $this->assertNotEquals($other, $ulid);
        $this->assertTrue($ulid->equals($other));
        $this->assertSame($converted, $ulid->{$method}());
        $this->assertSame($converted, $other->{$method}());
        $this->assertEquals($other, $ulid);
    }

    /**
     * @param non-empty-string $value
     */
    #[TestWith([self::ULID_STRING])]
    #[TestWith(['oifwhe4ydgfklshh6w1g6oeecf'])]
    #[TestWith([self::ULID_HEX])]
    #[TestWith(['017F22E279B07CC398C4DC0C0C07398F'])]
    #[TestWith([self::ULID_BYTES])]
    public function testSerializeIsTheSameAfterEveryFormIsConverted(string $value): void
    {
        $ulid = new Ulid($value);
        $serialized = serialize($ulid);

        $this->assertSame(self::ULID_STRING, $ulid->toString());
        $this->assertSame(self::ULID_STRING, (string) $ulid);
        $this->assertSame(self::ULID_HEX, $ulid->toHexadecimal());
        $this->assertSame(self::ULID_BYTES, $ulid->toBytes());
        $this->assertSame(self::ULID_BYTES, $ulid->getSortKey());
        $this->assertSame('"' . self::ULID_STRING . '"', json_encode($ulid));
        $this->assertSame($serialized, serialize($ulid));

        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(Ulid::class, $unserialized);
        $this->assertEquals(new Ulid($value), $unserialized);
        $this->assertSame(self::ULID_STRING, $unserialized->toString());
        $this->assertSame(self::ULID_HEX, $unserialized->toHexadecimal());
        $this->assertSame(self::ULID_BYTES, $unserialized->toBytes());
    }

    /**
     * @param non-empty-string $value
     */
    #[TestWith(["0000000000000000000000000\n"])]
    #[TestWith(["000000000000000000000000\u{e9}"])]
    #[TestWith(["0000000000000000000000000000000\n"])]
    #[TestWith(['+0000000000000000000000000'])]
    #[TestWith([' 0000000000000000000000000000000'])]
    public function testConstructorRefusesAStringOfTheRightLengthWithOtherCharacters(string $value): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid ULID: "%s"', ReadableValue::ofString($value)));

        new Ulid($value);
    }

    public function testConversionOfExcludedSymbols(): void
    {
        $ulid = new Ulid('7Z1ZIZiZLZlZ0ZOZoZZZZZZZZZ');

        $this->assertSame('7Z1Z1Z1Z1Z1Z0Z0Z0ZZZZZZZZZ', $ulid->toString());
    }

    public function testToHexadecimalAndBytesFromLowercaseUlid(): void
    {
        $ulid = new Ulid('01gg5qhjkp09jx275b1x4jj25f');

        $this->assertSame('01GG5QHJKP09JX275B1X4JJ25F', $ulid->toString());
        $this->assertSame('01840b78ca760265d11cab0f492908af', $ulid->toHexadecimal());
        $this->assertSame("\x01\x84\x0b\x78\xca\x76\x02\x65\xd1\x1c\xab\x0f\x49\x29\x08\xaf", $ulid->toBytes());
    }

    public function testToUuidWhenUlidBytesAreAlreadyForUuidVersion7(): void
    {
        $ulidBytes = "\x01\x7f\x22\xe2\x79\xb0\x7c\xc3\x98\xc4\xdc\x0c\x0c\x07\x39\x8f";
        $ulid = new Ulid($ulidBytes);
        $uuid = $ulid->toUuid()->toTypedUuid();

        $this->assertInstanceOf(UuidV7::class, $uuid);
        $this->assertSame(0, $ulid->compareTo($uuid));
        $this->assertFalse($ulid->equals($uuid));
    }

    public function testToUuidWhenUlidBytesAreForNonstandardUuid(): void
    {
        $ulidBytes = "\x01\x7f\x22\xe2\x79\xb0\x4c\xc3\x68\xc4\xdc\x0c\x0c\x07\x39\x8f";
        $ulid = new Ulid($ulidBytes);
        $uuid = $ulid->toUuid()->toTypedUuid();

        $this->assertInstanceOf(NonstandardUuid::class, $uuid);
        $this->assertSame(0, $ulid->compareTo($uuid));
        $this->assertFalse($ulid->equals($uuid));
    }

    public function testToUuidWhenUlidBytesHaveTheMicrosoftVariant(): void
    {
        $ulidBytes = "\x27\x43\x3d\x43\x01\x1d\x4a\x6a\xc1\x61\x15\x50\x86\x37\x92\xc9";
        $ulid = new Ulid($ulidBytes);
        $uuid = $ulid->toUuid();
        $typed = $uuid->toTypedUuid();

        $this->assertSame($ulid->toBytes(), $uuid->toBytes());
        $this->assertSame('27433d43-011d-4a6a-c161-1550863792c9', $uuid->toString());
        $this->assertSame($ulid->toInteger(), $uuid->toInteger());
        $this->assertSame(0, $ulid->compareTo($uuid));
        $this->assertSame(0, $uuid->compareTo($ulid));
        $this->assertInstanceOf(MicrosoftGuid::class, $typed);
        $this->assertSame($uuid->toString(), $typed->toString());
        $this->assertSame(0, $ulid->compareTo($typed));
    }

    public function testToUuidV7(): void
    {
        $expectedBytes = "\x01\x7f\x22\xe2\x79\xb0\x7c\xc3\xa8\xc4\xdc\x0c\x0c\x07\x39\x8f";

        $ulidBytes = "\x01\x7f\x22\xe2\x79\xb0\x4c\xc3\x68\xc4\xdc\x0c\x0c\x07\x39\x8f";
        $ulid = new Ulid($ulidBytes);
        $uuid = $ulid->toUuidV7();

        $this->assertSame($expectedBytes, $uuid->toBytes());
        $this->assertFalse($ulid->equals($uuid));
    }

    public function testGeneratedStringCreatorCreatesTheUlidTheConstructorCreates(): void
    {
        $string = '01HF7YAT3V0X5G28T5CY4TQKFF';

        $ulid = $this->creator()($string);
        $expected = new Ulid($string);

        $this->assertInstanceOf(Ulid::class, $ulid);
        $this->assertSame($string, $ulid->toString());
        $this->assertTrue($ulid->equals($expected));
        $this->assertSame($expected->toBytes(), $ulid->toBytes());
    }

    public function testGeneratedStringCreatorReturnsTheSameFunctionForAClass(): void
    {
        $this->assertSame($this->creator(), $this->creator());
    }

    public function testAUlidFromAGeneratedStringIsTheSameAfterSerialization(): void
    {
        $ulid = $this->creator()('01HF7YAT3V0X5G28T5CY4TQKFF');
        $unserialized = unserialize(serialize($ulid));

        $this->assertInstanceOf(Ulid::class, $unserialized);
        $this->assertTrue($ulid->equals($unserialized));
        $this->assertSame($ulid->toString(), $unserialized->toString());
    }

    /**
     * @return Closure(non-empty-string): Ulid
     */
    private function creator(): Closure
    {
        /** @var Closure(non-empty-string): Ulid */
        return Closure::bind(static fn (): Closure => Ulid::generatedStringCreator(), null, Ulid::class)();
    }
}
