<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid\Internal;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\NodeBasedUuid;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\UuidV1;
use Ramsey\Identifier\Uuid\UuidV3;
use Ramsey\Identifier\Uuid\UuidV4;
use Ramsey\Identifier\Uuid\UuidV5;
use Ramsey\Identifier\Uuid\UuidV6;
use Ramsey\Identifier\Uuid\UuidV7;
use Ramsey\Identifier\Uuid\UuidV8;
use Ramsey\Identifier\Uuid\Variant;
use Ramsey\Identifier\Uuid\Version;
use Ramsey\Test\Identifier\TestCase;

use function hex2bin;
use function json_encode;
use function serialize;
use function sprintf;
use function str_repeat;
use function unserialize;

class FromRawBytesTest extends TestCase
{
    private const string ZEROS = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00";
    private const string ONES = "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff";
    private const string VERSION_4 = "\x27\x43\x3d\x43\x01\x1d\x4a\x6a\x91\x61\x15\x50\x86\x37\x92\xc9";

    private const array CLASSES = [
        UuidV1::class => Version::GregorianTime,
        UuidV3::class => Version::NameMd5,
        UuidV4::class => Version::Random,
        UuidV5::class => Version::NameSha1,
        UuidV6::class => Version::ReorderedGregorianTime,
        UuidV7::class => Version::UnixTime,
        UuidV8::class => Version::Custom,
    ];

    /**
     * @param class-string<UuidV1 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8> $class
     */
    #[DataProvider('wrongLengthProvider')]
    public function testFromRawBytesThrowsForAStringThatIsNot16BytesLong(string $class, string $bytes): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'When applying the version and variant bits, the bytes must be a 16-byte octet string',
        );

        $class::fromRawBytes($bytes);
    }

    /**
     * @return array<string, array{class: class-string, bytes: string}>
     */
    public static function wrongLengthProvider(): array
    {
        $cases = [];

        foreach (self::CLASSES as $class => $version) {
            foreach ([0, 15, 17] as $length) {
                $cases[sprintf('version %d, %d bytes', $version->value, $length)] = [
                    'class' => $class,
                    'bytes' => str_repeat("\xff", $length),
                ];
            }
        }

        return $cases;
    }

    /**
     * @param class-string<UuidV1 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8> $class
     * @param non-empty-string $expectedHex
     */
    #[DataProvider('bytesProvider')]
    public function testFromRawBytesSetsTheVersionAndTheVariant(
        string $class,
        Version $version,
        string $bytes,
        string $expectedHex,
    ): void {
        $uuid = $class::fromRawBytes($bytes);

        $this->assertSame($class, $uuid::class);
        $this->assertSame($version, $uuid->getVersion());
        $this->assertSame(Variant::Rfc, $uuid->getVariant());
        $this->assertSame($expectedHex, $uuid->toHexadecimal());
        $this->assertSame(hex2bin($expectedHex), $uuid->toBytes());
    }

    /**
     * @param class-string<UuidV1 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8> $class
     * @param non-empty-string $expectedHex
     */
    #[DataProvider('bytesProvider')]
    public function testFromRawBytesCreatesTheUuidTheConstructorCreates(
        string $class,
        Version $version,
        string $bytes,
        string $expectedHex,
    ): void {
        $uuid = $class::fromRawBytes($bytes);
        $expected = new $class($expectedHex);

        $this->assertTrue($uuid->equals($expected));
        $this->assertSame(0, $uuid->compareTo($expected));
        $this->assertSame($expected->toString(), $uuid->toString());
        $this->assertSame($expected->toInteger(), $uuid->toInteger());
        $this->assertSame($expected->toUrn(), $uuid->toUrn());
        $this->assertSame(json_encode($expected), json_encode($uuid));
    }

    /**
     * @param class-string<UuidV1 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8> $class
     * @param non-empty-string $expectedHex
     */
    #[DataProvider('bytesProvider')]
    public function testAUuidFromRawBytesIsTheSameAfterSerialization(
        string $class,
        Version $version,
        string $bytes,
        string $expectedHex,
    ): void {
        $uuid = $class::fromRawBytes($bytes);
        $unserialized = unserialize(serialize($uuid));

        $this->assertSame(serialize(new $class($uuid->toBytes())), serialize($uuid));
        $this->assertInstanceOf($class, $unserialized);
        $this->assertSame($expectedHex, $unserialized->toHexadecimal());
        $this->assertTrue($uuid->equals($unserialized));
    }

    /**
     * @return array<string, array{class: class-string, version: Version, bytes: string, expectedHex: string}>
     */
    public static function bytesProvider(): array
    {
        $cases = [];

        foreach (self::CLASSES as $class => $version) {
            $cases[sprintf('version %d, zeros', $version->value)] = [
                'class' => $class,
                'version' => $version,
                'bytes' => self::ZEROS,
                'expectedHex' => sprintf('000000000000%x0008000000000000000', $version->value),
            ];

            $cases[sprintf('version %d, ones', $version->value)] = [
                'class' => $class,
                'version' => $version,
                'bytes' => self::ONES,
                'expectedHex' => sprintf('ffffffffffff%xfffbfffffffffffffff', $version->value),
            ];

            $cases[sprintf('version %d, the bytes of a version 4 UUID', $version->value)] = [
                'class' => $class,
                'version' => $version,
                'bytes' => self::VERSION_4,
                'expectedHex' => sprintf('27433d43011d%xa6a91611550863792c9', $version->value),
            ];
        }

        return $cases;
    }

    public function testEachClassCreatesObjectsOfItsOwnClass(): void
    {
        $first = UuidV4::fromRawBytes(self::VERSION_4);
        $second = UuidV7::fromRawBytes(self::VERSION_4);
        $third = UuidV4::fromRawBytes(self::VERSION_4);

        $this->assertSame(Version::Random, $first->getVersion());
        $this->assertSame('27433d43011d4a6a91611550863792c9', $first->toHexadecimal());
        $this->assertSame(Version::UnixTime, $second->getVersion());
        $this->assertSame('27433d43011d7a6a91611550863792c9', $second->toHexadecimal());
        $this->assertSame(Version::Random, $third->getVersion());
        $this->assertSame('27433d43011d4a6a91611550863792c9', $third->toHexadecimal());
    }

    /**
     * @param class-string<UuidV1 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8> $class
     */
    #[DataProvider('classProvider')]
    public function testAUuidFromRawBytesKeepsNoFormOfAnEarlierUuid(string $class, Version $version): void
    {
        $first = $class::fromRawBytes(self::ZEROS);

        // Convert the first UUID to each form, so that it keeps them.
        $firstString = $first->toString();
        $firstHexadecimal = $first->toHexadecimal();
        $firstBytes = $first->toBytes();

        if ($first instanceof NodeBasedUuid) {
            $this->assertSame('000000000000', $first->getNode());
        }

        $second = $class::fromRawBytes(self::ONES);

        $this->assertNotSame($first, $second);
        $this->assertSame(sprintf('ffffffff-ffff-%xfff-bfff-ffffffffffff', $version->value), $second->toString());
        $this->assertSame(sprintf('ffffffffffff%xfffbfffffffffffffff', $version->value), $second->toHexadecimal());
        $this->assertSame(hex2bin(sprintf('ffffffffffff%xfffbfffffffffffffff', $version->value)), $second->toBytes());

        if ($second instanceof NodeBasedUuid) {
            $this->assertSame('ffffffffffff', $second->getNode());
        }

        $this->assertSame($firstString, $first->toString());
        $this->assertSame($firstHexadecimal, $first->toHexadecimal());
        $this->assertSame($firstBytes, $first->toBytes());
        $this->assertSame(sprintf('00000000-0000-%x000-8000-000000000000', $version->value), $firstString);
    }

    /**
     * @param class-string<UuidV1 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8> $class
     */
    #[DataProvider('classProvider')]
    public function testGeneratedStringCreatorCreatesTheUuidTheConstructorCreates(string $class, Version $version): void
    {
        $string = sprintf('27433d43-011d-%xa6a-9161-1550863792c9', $version->value);

        $uuid = $this->creator($class)($string);
        $expected = new $class($string);

        $this->assertInstanceOf($class, $uuid);
        $this->assertSame($string, $uuid->toString());
        $this->assertTrue($uuid->equals($expected));
        $this->assertSame($expected->toBytes(), $uuid->toBytes());
    }

    public function testGeneratedStringCreatorReturnsTheSameFunctionForAClass(): void
    {
        $this->assertSame($this->creator(UuidV4::class), $this->creator(UuidV4::class));
        $this->assertNotSame($this->creator(UuidV4::class), $this->creator(UuidV7::class));
        $this->assertInstanceOf(UuidV7::class, $this->creator(UuidV7::class)('018b6f5c-1a2b-7c3d-8e4f-0a1b2c3d4e5f'));
    }

    public function testAUuidFromAGeneratedStringIsTheSameAfterSerialization(): void
    {
        $uuid = $this->creator(UuidV4::class)('27433d43-011d-4a6a-9161-1550863792c9');
        $unserialized = unserialize(serialize($uuid));

        $this->assertInstanceOf(UuidV4::class, $unserialized);
        $this->assertTrue($uuid->equals($unserialized));
        $this->assertSame($uuid->toString(), $unserialized->toString());
    }

    /**
     * @param class-string<UuidV1 | UuidV3 | UuidV4 | UuidV5 | UuidV6 | UuidV7 | UuidV8> $class
     *
     * @return Closure(non-empty-string): Uuid
     */
    private function creator(string $class): Closure
    {
        /** @var Closure(non-empty-string): Uuid */
        return Closure::bind(static fn (): Closure => $class::generatedStringCreator(), null, $class)();
    }

    /**
     * @return array<string, array{class: class-string, version: Version}>
     */
    public static function classProvider(): array
    {
        $cases = [];

        foreach (self::CLASSES as $class => $version) {
            $cases[sprintf('version %d', $version->value)] = ['class' => $class, 'version' => $version];
        }

        return $cases;
    }
}
