<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use FastUuid\Exception\UnsupportedOperationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Exception\RandomSourceFailure;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Uuid\UuidV4;
use Ramsey\Identifier\Uuid\UuidV4Factory;
use Ramsey\Test\Identifier\ReplacedFunctions;
use Ramsey\Test\Identifier\TestCase;
use Random\RandomException;
use RuntimeException;

use function dechex;
use function hex2bin;
use function sprintf;

class UuidV4FactoryTest extends TestCase
{
    private UuidV4Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new UuidV4Factory();
    }

    public function testCreateFromBytes(): void
    {
        $uuid = $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x4f\xff\x8f\xff\xff\xff\xff\xff\xff\xff");

        $this->assertSame('ffffffff-ffff-4fff-8fff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromBytesThrowsException(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 16-byte octet string');

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x4f\xff\x8f\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromBytesThrowsExceptionForNonVersion4Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(
            'Invalid version 4 UUID: "\xff\xff\xff\xff\xff\xff\x1f\xff\x8f\xff\xff\xff\xff\xff\xff\xff"',
        );

        $this->factory->createFromBytes("\xff\xff\xff\xff\xff\xff\x1f\xff\x8f\xff\xff\xff\xff\xff\xff\xff");
    }

    public function testCreateFromIntegerWithMaxInteger(): void
    {
        $uuid = $this->factory->createFromInteger('340282366920937632322261936355783213055');

        $this->assertSame('ffffffff-ffff-4fff-bfff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromIntegerWithMinInteger(): void
    {
        $uuid = $this->factory->createFromInteger('302240678275694148452352');

        $this->assertSame('00000000-0000-4000-8000-000000000000', $uuid->toString());
    }

    public function testCreateFromIntegerThrowsExceptionForInvalidInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid integer: "foobar"');

        /** @phpstan-ignore-next-line */
        $this->factory->createFromInteger('foobar');
    }

    #[DataProvider('createFromIntegerNotAnIntegerProvider')]
    public function testCreateFromIntegerThrowsExceptionForStringThatIsNotAnInteger(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage(sprintf('Invalid integer: "%s"', ReadableValue::ofString($input)));

        /** @phpstan-ignore argument.type */
        $this->factory->createFromInteger($input);
    }

    /**
     * @return list<array{input: string}>
     */
    public static function createFromIntegerNotAnIntegerProvider(): array
    {
        return [
            ['input' => '+302240678275694148452352'],
            ['input' => '0302240678275694148452352'],
            ['input' => '302240678275694148452352.0'],
            ['input' => '302240678275694148452352e0'],
            ['input' => ' 302240678275694148452352'],
            ['input' => ''],
        ];
    }

    #[DataProvider('createFromIntegerNegativeStringProvider')]
    public function testCreateFromIntegerThrowsExceptionForNegativeStringInteger(string $input): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid version 4 UUID: ' . $input);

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
            ['input' => '-302240678275694148452352'],
        ];
    }

    public function testCreateFromIntegerThrowsExceptionForNegativeNativeInteger(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid version 4 UUID: -1');

        /** @phpstan-ignore argument.type */
        $this->factory->createFromInteger(-1);
    }

    public function testCreateFromIntegerThrowsExceptionForNonVersion4Uuid(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('Invalid version 4 UUID: 0');

        $this->factory->createFromInteger(0);
    }

    public function testCreateFromString(): void
    {
        $uuid = $this->factory->createFromString('ffffffff-ffff-4fff-8fff-ffffffffffff');

        $this->assertSame('ffffffff-ffff-4fff-8fff-ffffffffffff', $uuid->toString());
    }

    public function testCreateFromStringThrowsExceptionForWrongLength(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffffffff-ffff-4fff-8fff-fffffffffffff');
    }

    public function testCreateFromStringThrowsExceptionForWrongFormat(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a UUID in standard string representation');

        $this->factory->createFromString('ffff-ffffffff-4fff-8fff-ffffffffffff');
    }

    public function testCreateFromHexadecimal(): void
    {
        $uuid = $this->factory->createFromHexadecimal('27433d43011d4a6a91611550863792c9');

        $this->assertSame('27433d43-011d-4a6a-9161-1550863792c9', $uuid->toString());
    }

    #[DataProvider('createFromHexadecimalThrowsExceptionProvider')]
    public function testCreateFromHexadecimalThrowsExceptionForInvalidHexadecimal(string $hexadecimal): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessage('The identifier must be a 32-character hexadecimal string');

        $this->factory->createFromHexadecimal($hexadecimal);
    }

    /**
     * @return array<string, array{hexadecimal: string}>
     */
    public static function createFromHexadecimalThrowsExceptionProvider(): array
    {
        return [
            'too short' => ['hexadecimal' => '27433d43011d4a6a91611550863792c'],
            'too long' => ['hexadecimal' => '27433d43011d4a6a91611550863792c9a'],
            'not hexadecimal' => ['hexadecimal' => '27433d43011d4a6a91611550863792cg'],
        ];
    }

    public function testCreateSetsTheVersionAndVariantOn18RandomBytes(): void
    {
        $lengths = [];
        ReplacedFunctions::replace('random_bytes', static function (int $length) use (&$lengths): string {
            $lengths[] = $length;

            return "\x01\x02\x03\x04\x05\x06\x07\x08\x09\xfa\x0b\x0c\x0d\x0e\x0f\x10\x11\x12";
        });

        $this->assertSame('01020304-5060-4809-a0b0-0d0e0f101112', $this->factory->create()->toString());
        $this->assertSame([18], $lengths);
    }

    public function testCreateDrawsNewRandomBytesForEachUuid(): void
    {
        ReplacedFunctions::returns(
            'random_bytes',
            "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00",
            "\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff\xff",
        );

        $this->assertSame('00000000-0000-4000-8000-000000000000', $this->factory->create()->toString());
        $this->assertSame('ffffffff-ffff-4fff-bfff-ffffffffffff', $this->factory->create()->toString());
    }

    #[DataProvider('variantDigitProvider')]
    public function testCreateSetsTheVariantForEveryDigit(string $digit, string $expected): void
    {
        ReplacedFunctions::returns('random_bytes', hex2bin('0000000000000000000' . $digit . '0000000000000000'));

        $this->assertSame($expected, $this->factory->create()->toString()[19]);
    }

    /**
     * @return list<array{digit: string, expected: string}>
     */
    public static function variantDigitProvider(): array
    {
        $expected = ['8', '9', 'a', 'b', '8', '9', 'a', 'b', '8', '9', 'a', 'b', '8', '9', 'a', 'b'];
        $cases = [];

        foreach ($expected as $value => $character) {
            $cases[] = ['digit' => dechex($value), 'expected' => $character];
        }

        return $cases;
    }

    public function testCreatePassesOnTheStringOfTheExtension(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::returns('uuid_v4', '4d7a8000-8000-4000-8000-000000000001');
        ReplacedFunctions::throws('random_bytes', new RuntimeException('PHP was reached'));

        $uuid = $this->factory->create();

        $this->assertSame('4d7a8000-8000-4000-8000-000000000001', $uuid->toString());
    }

    public function testCreateMakesTheUuidItselfWhenTheExtensionThrows(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::throws('uuid_v4', new RandomException('The extension failed'));
        ReplacedFunctions::returns(
            'random_bytes',
            "\x01\x02\x03\x04\x05\x06\x07\x08\x09\xfa\x0b\x0c\x0d\x0e\x0f\x10\x11\x12",
        );

        $this->assertSame('01020304-5060-4809-a0b0-0d0e0f101112', $this->factory->create()->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateMakesTheUuidItselfWhenTheExtensionThrowsItsOwnException(): void
    {
        $this->pretendFastUuid();

        ReplacedFunctions::throws('uuid_v4', new UnsupportedOperationException('The extension failed'));
        ReplacedFunctions::returns(
            'random_bytes',
            "\x01\x02\x03\x04\x05\x06\x07\x08\x09\xfa\x0b\x0c\x0d\x0e\x0f\x10\x11\x12",
        );

        $this->assertSame('01020304-5060-4809-a0b0-0d0e0f101112', $this->factory->create()->toString());
    }

    #[RequiresPhpExtension('fast_uuid')]
    public function testCreateWithTheLoadedExtension(): void
    {
        $this->useFastUuid();

        $uuid = $this->factory->create();

        $this->assertTrue((new UuidV4($uuid->toString()))->equals($uuid));
    }

    public function testCreateReturnsAUuidTheConstructorAccepts(): void
    {
        $uuid = $this->factory->create();
        $copy = new UuidV4($uuid->toString());

        $this->assertTrue($copy->equals($uuid));
        $this->assertSame($uuid->toBytes(), $copy->toBytes());
    }

    public function testCreateThrowsWhenTheRandomSourceFails(): void
    {
        $failure = new RandomException('no random source');
        ReplacedFunctions::throws('random_bytes', $failure);

        try {
            $this->factory->create();
            $this->fail('A UUID was created without a random source');
        } catch (RandomSourceFailure $exception) {
            $this->assertSame('Unable to get random bytes from the system', $exception->getMessage());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testCreateThrowsARandomExceptionWhenTheRandomSourceFails(): void
    {
        ReplacedFunctions::throws('random_bytes', new RandomException('no random source'));

        $this->expectException(RandomException::class);
        $this->expectExceptionMessage('Unable to get random bytes from the system');

        $this->factory->create();
    }
}
