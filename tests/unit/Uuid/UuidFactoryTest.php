<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Service\Dce\StaticDce;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\DceDomain;
use Ramsey\Identifier\Uuid\MaxUuid;
use Ramsey\Identifier\Uuid\NamespaceId;
use Ramsey\Identifier\Uuid\NilUuid;
use Ramsey\Identifier\Uuid\NonstandardUuid;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\UuidV1;
use Ramsey\Identifier\Uuid\UuidV2;
use Ramsey\Identifier\Uuid\UuidV3;
use Ramsey\Identifier\Uuid\UuidV4;
use Ramsey\Identifier\Uuid\UuidV5;
use Ramsey\Identifier\Uuid\UuidV6;
use Ramsey\Identifier\Uuid\UuidV7;
use Ramsey\Identifier\Uuid\UuidV8;
use Ramsey\Identifier\Uuid\Version;
use Ramsey\Test\Identifier\TestCase;
use ReflectionObject;

use function serialize;
use function sprintf;
use function str_ends_with;
use function substr;
use function unserialize;

use const PHP_INT_MAX;

class UuidFactoryTest extends TestCase
{
    private UuidFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new UuidFactory();
    }

    /**
     * @param non-empty-string $bytes
     * @param class-string<Uuid> $expectedType
     */
    #[DataProvider('createFromBytesProvider')]
    public function testCreateFromBytes(string $bytes, string $expectedType): void
    {
        $uuid = $this->factory->createFromBytes($bytes);

        $this->assertInstanceOf($expectedType, $uuid->toTypedUuid());
    }

    /**
     * @return list<array{bytes: non-empty-string, expectedType: class-string<Uuid>}>
     */
    public static function createFromBytesProvider(): array
    {
        return [
            [
                'bytes' => "\0\0\0\0\0\0\x10\0\xa0\0\0\0\0\0\0\0",
                'expectedType' => UuidV1::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\x20\0\xa0\x02\0\0\0\0\0\0",
                'expectedType' => UuidV2::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\x30\0\xa0\0\0\0\0\0\0\0",
                'expectedType' => UuidV3::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\x40\0\xa0\0\0\0\0\0\0\0",
                'expectedType' => UuidV4::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\x50\0\xa0\0\0\0\0\0\0\0",
                'expectedType' => UuidV5::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\x60\0\xa0\0\0\0\0\0\0\0",
                'expectedType' => UuidV6::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\x70\0\xa0\0\0\0\0\0\0\0",
                'expectedType' => UuidV7::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\x80\0\xa0\0\0\0\0\0\0\0",
                'expectedType' => UuidV8::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0",
                'expectedType' => NilUuid::class,
            ],
            [
                'bytes' => "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff",
                'expectedType' => MaxUuid::class,
            ],
            [
                'bytes' => "\0\0\0\0\0\0\0\0\xc0\0\0\0\0\0\0\0",
                'expectedType' => NonstandardUuid::class,
            ],
        ];
    }

    /**
     * @param non-empty-string $input
     */
    #[DataProvider('createFromBytesInvalidInputProvider')]
    public function testCreateFromBytesThrowsExceptionForInvalidInput(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-byte octet string');

        $this->factory->createFromBytes($input);
    }

    /**
     * @return list<array{input: string}>
     */
    public static function createFromBytesInvalidInputProvider(): array
    {
        return [
            ['input' => "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0"],
            ['input' => "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0"],
            ['input' => '00000000-0000-1000-a000-000000000000'],
            ['input' => '0000000000001000a000000000000000'],
            ['input' => '123.456'],
            ['input' => '340282366920937405648670758612812955647'],
        ];
    }

    /**
     * @param class-string<Uuid> $expectedType
     */
    #[DataProvider('createFromHexadecimalProvider')]
    public function testCreateFromHexadecimal(string $hexadecimal, string $expectedType): void
    {
        $uuid = $this->factory->createFromHexadecimal($hexadecimal);

        $this->assertInstanceOf($expectedType, $uuid->toTypedUuid());
    }

    /**
     * @return list<array{hexadecimal: non-empty-string, expectedType: class-string<Uuid>}>
     */
    public static function createFromHexadecimalProvider(): array
    {
        return [
            [
                'hexadecimal' => '0000000000001000a000000000000000',
                'expectedType' => UuidV1::class,
            ],
            [
                'hexadecimal' => '0000000000002000a002000000000000',
                'expectedType' => UuidV2::class,
            ],
            [
                'hexadecimal' => '0000000000003000a000000000000000',
                'expectedType' => UuidV3::class,
            ],
            [
                'hexadecimal' => '0000000000004000a000000000000000',
                'expectedType' => UuidV4::class,
            ],
            [
                'hexadecimal' => '0000000000005000a000000000000000',
                'expectedType' => UuidV5::class,
            ],
            [
                'hexadecimal' => '0000000000006000a000000000000000',
                'expectedType' => UuidV6::class,
            ],
            [
                'hexadecimal' => '0000000000007000a000000000000000',
                'expectedType' => UuidV7::class,
            ],
            [
                'hexadecimal' => '0000000000008000a000000000000000',
                'expectedType' => UuidV8::class,
            ],
            [
                'hexadecimal' => '00000000000000000000000000000000',
                'expectedType' => NilUuid::class,
            ],
            [
                'hexadecimal' => 'ffffffffffffffffffffffffffffffff',
                'expectedType' => MaxUuid::class,
            ],
            [
                'hexadecimal' => '0000000000000000c000000000000000',
                'expectedType' => NonstandardUuid::class,
            ],
        ];
    }

    #[DataProvider('createFromHexadecimalInvalidInputProvider')]
    public function testCreateFromHexadecimalThrowsExceptionForInvalidInput(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 32-character hexadecimal string');

        $this->factory->createFromHexadecimal($input);
    }

    /**
     * @return list<array{input: string}>
     */
    public static function createFromHexadecimalInvalidInputProvider(): array
    {
        return [
            ['input' => "\0\0\0\0\0\0\x10\0\xa0\0\0\0\0\0\0\0"],
            ['input' => '00000000-0000-1000-a000-000000000000'],
            ['input' => '123.456'],
            ['input' => '340282366920937405648670758612812955647'],
            ['input' => 'fffffffffffffffffffffffffffffffff'],
        ];
    }

    public function testCreateFromIntegerThrowsExceptionForNegativeNativeInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Unable to create a UUID from a negative integer');

        /** @phpstan-ignore argument.type */
        $this->factory->createFromInteger(-1);
    }

    #[DataProvider('createFromIntegerNegativeStringProvider')]
    public function testCreateFromIntegerThrowsExceptionForNegativeStringInteger(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Unable to create a UUID from a negative integer');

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

    #[TestWith(['340282366920938463463374607431768211456'])]
    #[TestWith(['340282366920938463463374607431768211457'])]
    #[TestWith(['99999999999999999999999999999999999999999999999999'])]
    public function testCreateFromIntegerThrowsExceptionForIntegerThatIsTooLarge(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid UUID: ' . $input);

        /** @phpstan-ignore argument.type */
        $this->factory->createFromInteger($input);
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
     * @param int<0, max> | numeric-string $value
     * @param class-string<Uuid> $expectedType
     */
    #[DataProvider('createFromIntegerProvider')]
    public function testCreateFromInteger(int | string $value, string $expectedType): void
    {
        $uuid = $this->factory->createFromInteger($value);

        $this->assertInstanceOf($expectedType, $uuid->toTypedUuid());
    }

    /**
     * @return list<array{value: int | numeric-string, expectedType: class-string<Uuid>}>
     */
    public static function createFromIntegerProvider(): array
    {
        return [
            [
                'value' => '340282366920937405648670758612812955647',
                'expectedType' => UuidV1::class,
            ],
            [
                'value' => '340282366920937481206463271358028578815',
                'expectedType' => UuidV2::class,
            ],
            [
                'value' => '340282366920937556764398210441459793919',
                'expectedType' => UuidV3::class,
            ],
            [
                'value' => '340282366920937632322261936355783213055',
                'expectedType' => UuidV4::class,
            ],
            [
                'value' => '340282366920937707880125662270106632191',
                'expectedType' => UuidV5::class,
            ],
            [
                'value' => '340282366920937783437989388184430051327',
                'expectedType' => UuidV6::class,
            ],
            [
                'value' => '340282366920937858995853114098753470463',
                'expectedType' => UuidV7::class,
            ],
            [
                'value' => '340282366920937934553716840013076889599',
                'expectedType' => UuidV8::class,
            ],
            [
                'value' => '0',
                'expectedType' => NilUuid::class,
            ],
            [
                'value' => 0,
                'expectedType' => NilUuid::class,
            ],
            [
                'value' => '340282366920938463463374607431768211455',
                'expectedType' => MaxUuid::class,
            ],
            [
                'value' => PHP_INT_MAX,
                'expectedType' => NonstandardUuid::class,
            ],
            [
                'value' => (string) PHP_INT_MAX,
                'expectedType' => NonstandardUuid::class,
            ],
        ];
    }

    /**
     * @param non-empty-string $value
     * @param class-string<Uuid> $expectedType
     */
    #[DataProvider('createFromStringProvider')]
    public function testCreateFromString(string $value, string $expectedType): void
    {
        $uuid = $this->factory->createFromString($value);

        $this->assertInstanceOf($expectedType, $uuid->toTypedUuid());
    }

    /**
     * @return list<array{value: non-empty-string, expectedType: class-string<Uuid>}>
     */
    public static function createFromStringProvider(): array
    {
        return [
            [
                'value' => '00000000-0000-1000-a000-000000000000',
                'expectedType' => UuidV1::class,
            ],
            [
                'value' => '00000000-0000-2000-a002-000000000000',
                'expectedType' => UuidV2::class,
            ],
            [
                'value' => '00000000-0000-3000-a000-000000000000',
                'expectedType' => UuidV3::class,
            ],
            [
                'value' => '00000000-0000-4000-a000-000000000000',
                'expectedType' => UuidV4::class,
            ],
            [
                'value' => '00000000-0000-5000-a000-000000000000',
                'expectedType' => UuidV5::class,
            ],
            [
                'value' => '00000000-0000-6000-a000-000000000000',
                'expectedType' => UuidV6::class,
            ],
            [
                'value' => '00000000-0000-7000-a000-000000000000',
                'expectedType' => UuidV7::class,
            ],
            [
                'value' => '00000000-0000-8000-a000-000000000000',
                'expectedType' => UuidV8::class,
            ],
            [
                'value' => '00000000-0000-0000-0000-000000000000',
                'expectedType' => NilUuid::class,
            ],
            [
                'value' => 'ffffffff-ffff-ffff-ffff-ffffffffffff',
                'expectedType' => MaxUuid::class,
            ],
            [
                'value' => '00000000-0000-0000-c000-000000000000',
                'expectedType' => NonstandardUuid::class,
            ],
        ];
    }

    /**
     * @param non-empty-string $input
     */
    #[DataProvider('createFromStringInvalidInputProvider')]
    public function testCreateFromStringThrowsExceptionForInvalidInput(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString($input);
    }

    /**
     * @return list<array{input: string}>
     */
    public static function createFromStringInvalidInputProvider(): array
    {
        return [
            ['input' => "\0\0\0\0\0\0\x10\0\xa0\0\0\0\0\0\0\0"],
            ['input' => '0000000000001000a000000000000000'],
            ['input' => '123.456'],
            ['input' => '340282366920937405648670758612812955647'],
        ];
    }

    public function testUuid1WithParams(): void
    {
        $uuid = $this->factory->v1('0', 0, new DateTimeImmutable('1582-10-15 00:00:00'));

        $this->assertSame('00000000-0000-1000-8000-010000000000', $uuid->toString());
    }

    public function testUuid2WithParams(): void
    {
        $uuid = $this->factory->v2(DceDomain::Org, 54321, '0', 0, new DateTimeImmutable('1582-10-15 00:00:00'));

        $this->assertSame('0000d431-0000-2000-8002-010000000000', $uuid->toString());
    }

    public function testUuid3(): void
    {
        $name = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.';

        $u1 = $this->factory->v3('0000000000001000a000000000000000', $name);
        $u2 = $this->factory->v3('00000000-0000-1000-a000-000000000000', $name);
        $u3 = $this->factory->v3("\x00\x00\x00\x00\x00\x00\x10\x00\xa0\x00\x00\x00\x00\x00\x00\x00", $name);
        $u4 = $this->factory->v3($this->factory->createFromString('00000000-0000-1000-a000-000000000000'), $name);

        $this->assertSame('f541b9be-817b-3b15-9fb1-4647a6569948', $u1->toString());
        $this->assertTrue($u1->equals($u2));
        $this->assertTrue($u2->equals($u3));
        $this->assertTrue($u3->equals($u4));
        $this->assertTrue($u4->equals($u1));
    }

    public function testUuid3ThrowsExceptionForInvalidNamespace(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid UUID namespace: "foobar"');

        $this->factory->v3('foobar', '');
    }

    public function testUuid3ShowsANamespaceThatIsNotUtf8AsEscapes(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid UUID namespace: "caf\xe9"');

        $this->factory->v3("caf\xe9", '');
    }

    public function testUuid3ShowsAUtf8NamespaceAsGiven(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid UUID namespace: "café"');

        $this->factory->v3('café', '');
    }

    public function testUuid3WithNamespaceId(): void
    {
        $uuid = $this->factory->v3(NamespaceId::Url, 'https://www.php.net');

        $this->assertSame('3f703955-aaba-3e70-a3cb-baff6aa3b28f', $uuid->toString());
    }

    public function testUuid4(): void
    {
        $uuid = $this->factory->v4();

        $this->assertSame(Version::Random, $uuid->getVersion());
    }

    public function testUuid5(): void
    {
        $name = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.';

        $u1 = $this->factory->v5('0000000000001000a000000000000000', $name);
        $u2 = $this->factory->v5('00000000-0000-1000-a000-000000000000', $name);
        $u3 = $this->factory->v5("\x00\x00\x00\x00\x00\x00\x10\x00\xa0\x00\x00\x00\x00\x00\x00\x00", $name);
        $u4 = $this->factory->v5($this->factory->createFromString('00000000-0000-1000-a000-000000000000'), $name);

        $this->assertSame('ed97768f-7db1-56b5-88d3-6ad216860509', $u1->toString());
        $this->assertTrue($u1->equals($u2));
        $this->assertTrue($u2->equals($u3));
        $this->assertTrue($u3->equals($u4));
        $this->assertTrue($u4->equals($u1));
    }

    public function testUuid5ThrowsExceptionForInvalidNamespace(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid UUID namespace: "foobar"');

        $this->factory->v5('foobar', '');
    }

    public function testUuid5ShowsANamespaceThatIsNotUtf8AsEscapes(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid UUID namespace: "caf\xe9"');

        $this->factory->v5("caf\xe9", '');
    }

    public function testUuid5WithNamespaceId(): void
    {
        $uuid = $this->factory->v5(NamespaceId::Url, 'https://www.php.net');

        $this->assertSame('a8f6ae40-d8a7-58f0-be05-a22f94eca9ec', $uuid->toString());
    }

    public function testUuid6WithParams(): void
    {
        $uuid = $this->factory->v6('0', 0, new DateTimeImmutable('1582-10-15 00:00:00'));

        $this->assertSame('00000000-0000-6000-8000-010000000000', $uuid->toString());
    }

    public function testUuid7WithParams(): void
    {
        $uuid = $this->factory->v7(new DateTimeImmutable('1970-01-01 00:00:00'));

        $this->assertSame('00000000-0000-7', substr($uuid->toString(), 0, 15));
    }

    public function testUuid8(): void
    {
        $uuid = $this->factory->v8("\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00");

        $this->assertSame('00000000-0000-8000-8000-000000000000', $uuid->toString());
    }

    public function testCreate(): void
    {
        $uuid = $this->factory->create();

        $this->assertSame(Version::Random, $uuid->getVersion());
    }

    public function testMax(): void
    {
        $uuid = $this->factory->max();

        $this->assertSame('ffffffff-ffff-ffff-ffff-ffffffffffff', $uuid->toString());
    }

    public function testNil(): void
    {
        $uuid = $this->factory->nil();

        $this->assertSame('00000000-0000-0000-0000-000000000000', $uuid->toString());
    }

    /**
     * @param non-empty-string $input
     */
    #[TestWith(['27433D43011D4A6A91611550863792C9'])]
    #[TestWith(['27433D43-011D-4A6A-9161-1550863792C9'])]
    public function testUppercaseInputGivesLowercaseHexadecimal(string $input): void
    {
        $uuid = new UuidV4($input);

        $this->assertSame('27433d43011d4a6a91611550863792c9', $uuid->toHexadecimal());
    }

    public function testBuildsAVersionFactoryOnlyWhenItIsNeeded(): void
    {
        $factory = new UuidFactory();

        $this->assertSame([], $this->builtVersionFactories($factory));

        $factory->createFromString('27433d43-011d-4a6a-9161-1550863792c9');
        $factory->max();
        $factory->nil();

        $this->assertSame([], $this->builtVersionFactories($factory));

        $factory->v4();

        $this->assertSame(['v4Factory'], $this->builtVersionFactories($factory));

        $factory->create();

        $this->assertSame(['v4Factory'], $this->builtVersionFactories($factory));
    }

    /**
     * @return list<string>
     */
    private function builtVersionFactories(UuidFactory $factory): array
    {
        $built = [];

        foreach ((new ReflectionObject($factory))->getProperties() as $property) {
            if (str_ends_with($property->getName(), 'Factory') && $property->getValue($factory) !== null) {
                $built[] = $property->getName();
            }
        }

        return $built;
    }

    public function testAFactoryThatHasCreatedUuidsMayBeSerialized(): void
    {
        $factory = new UuidFactory();
        $factory->v1();
        $factory->v4();
        $factory->v6();
        $factory->v7();

        $unserialized = unserialize(serialize($factory));

        $this->assertInstanceOf(UuidFactory::class, $unserialized);
        $this->assertSame(Version::GregorianTime, $unserialized->v1()->getVersion());
        $this->assertSame(Version::Random, $unserialized->v4()->getVersion());
        $this->assertSame(Version::ReorderedGregorianTime, $unserialized->v6()->getVersion());
        $this->assertSame(Version::UnixTime, $unserialized->v7()->getVersion());
    }

    public function testNicAndDceMayBeNull(): void
    {
        $factory = new UuidFactory(null, null);
        $namespace = $factory->v4();

        $this->assertSame(Version::V1, $factory->v1()->getVersion());
        $this->assertSame(Version::V2, $factory->v2()->getVersion());
        $this->assertSame(Version::V3, $factory->v3($namespace, 'name')->getVersion());
        $this->assertSame(Version::V4, $factory->create()->getVersion());
        $this->assertSame(Version::V5, $factory->v5($namespace, 'name')->getVersion());
        $this->assertSame(Version::V6, $factory->v6()->getVersion());
        $this->assertSame(Version::V7, $factory->v7()->getVersion());
        $this->assertSame(Version::V8, $factory->v8($namespace->toBytes())->getVersion());
    }

    public function testUsesTheNicItIsGiven(): void
    {
        $factory = new UuidFactory(nic: new StaticNic('0102030405ff'));

        $this->assertSame('0102030405ff', $factory->v1()->getNode());
        $this->assertSame('0102030405ff', $factory->v2(localIdentifier: 1)->getNode());
        $this->assertSame('0102030405ff', $factory->v6()->getNode());
    }

    public function testUsesTheDceItIsGiven(): void
    {
        $factory = new UuidFactory(dce: new StaticDce(1001, 2002, 3003));

        $this->assertSame(1001, $factory->v2()->getLocalIdentifier());
        $this->assertSame(2002, $factory->v2(DceDomain::Group)->getLocalIdentifier());
        $this->assertSame(3003, $factory->v2(DceDomain::Org)->getLocalIdentifier());
    }

    public function testTakesTheNicBeforeTheDce(): void
    {
        $factory = new UuidFactory(new StaticNic('0102030405ff'), new StaticDce(1001));
        $uuid = $factory->v2();

        $this->assertSame('0102030405ff', $uuid->getNode());
        $this->assertSame(1001, $uuid->getLocalIdentifier());
    }

    #[TestWith(['340282366920938463463374607431768211456'])]
    #[TestWith(['99999999999999999999999999999999999999999'])]
    public function testCreateFromIntegerSaysWhyAnIntegerIsTooLarge(string $value): void
    {
        try {
            /** @phpstan-ignore argument.type (the factory must refuse an integer of more than 128 bits) */
            $this->factory->createFromInteger($value);
        } catch (InvalidArgument $exception) {
            $this->assertSame('Invalid UUID: ' . $value, $exception->getMessage());
            $this->assertInstanceOf(InvalidArgument::class, $exception->getPrevious());
            $this->assertStringStartsWith(
                'The integer must not be greater than 340282366920938463463374607431768211455',
                $exception->getPrevious()->getMessage(),
            );

            return;
        }

        $this->fail('Expected the factory to refuse the integer');
    }
}
