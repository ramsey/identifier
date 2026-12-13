<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Internal\ReadableValue;
use Ramsey\Identifier\Uuid\MicrosoftGuidFactory;
use Ramsey\Identifier\Uuid\UuidV1Factory;
use Ramsey\Identifier\Uuid\UuidV2Factory;
use Ramsey\Identifier\Uuid\UuidV3Factory;
use Ramsey\Identifier\Uuid\UuidV4Factory;
use Ramsey\Identifier\Uuid\UuidV5Factory;
use Ramsey\Identifier\Uuid\UuidV6Factory;
use Ramsey\Identifier\Uuid\UuidV7Factory;
use Ramsey\Identifier\Uuid\UuidV8Factory;
use Ramsey\Identifier\UuidFactory;
use Ramsey\Test\Identifier\TestCase;

use function hex2bin;
use function sprintf;
use function str_replace;
use function strtoupper;

use const PHP_INT_MAX;

/**
 * Tests what each UUID factory says when it refuses a value
 */
class FactoryRefusalsTest extends TestCase
{
    private const string NOT_BYTES = 'The identifier must be a 16-byte octet string';
    private const string NOT_HEXADECIMAL = 'The identifier must be a 32-character hexadecimal string';
    private const string NOT_STRING = 'The identifier must be a UUID in standard string representation';

    /**
     * @param non-empty-string $refused A UUID string the factory's class refuses
     */
    #[DataProvider('factoryProvider')]
    public function testCreateFromBytesRefusals(UuidFactory $factory, string $kind, string $refused): void
    {
        /** @var non-empty-string $bytes */
        $bytes = hex2bin(str_replace('-', '', $refused));

        $this->assertRefusal(self::NOT_BYTES, static fn () => $factory->createFromBytes("\x00"));
        $this->assertRefusal(self::NOT_BYTES, static fn () => $factory->createFromBytes($bytes . "\x00"));
        $this->assertRefusal(self::NOT_BYTES, static fn () => $factory->createFromBytes($refused));
        $this->assertRefusal(
            sprintf('Invalid %s: "%s"', $kind, ReadableValue::ofBytes($bytes)),
            static fn () => $factory->createFromBytes($bytes),
        );
    }

    /**
     * @param non-empty-string $refused A UUID string the factory's class refuses
     */
    #[DataProvider('factoryProvider')]
    public function testCreateFromHexadecimalRefusals(UuidFactory $factory, string $kind, string $refused): void
    {
        $hexadecimal = str_replace('-', '', $refused);

        foreach (
            [
                '',
                $hexadecimal . '0',
                $refused,
                'g123456789abcdef0123456789abcdef',
                "0123456789abcdef0123456789abcde\n",
                '0123456789abcdef-123456789abcdef',
                ' 123456789abcdef0123456789abcdef',
            ] as $value
        ) {
            $this->assertRefusal(self::NOT_HEXADECIMAL, static fn () => $factory->createFromHexadecimal($value));
        }

        foreach ([$hexadecimal, strtoupper($hexadecimal)] as $value) {
            $this->assertRefusal(
                sprintf('Invalid %s: "%s"', $kind, ReadableValue::ofIdentifier($value)),
                static fn () => $factory->createFromHexadecimal($value),
            );
        }
    }

    /**
     * @param non-empty-string $refused A UUID string the factory's class refuses
     */
    #[DataProvider('factoryProvider')]
    public function testCreateFromStringRefusals(UuidFactory $factory, string $kind, string $refused): void
    {
        /** @var non-empty-string $hexadecimal */
        $hexadecimal = str_replace('-', '', $refused);

        foreach (
            [
                '0',
                $refused . '0',
                $hexadecimal,
                '01234567-89ab-cdef-0123-456789abcdeg',
                "01234567-89ab-cdef-0123-456789abcde\n",
                '01234567-89ab-cdef-0123456789ab-cdef',
                '0123456789ab-cdef-0123-4567-89abcdef',
                '{1234567-89ab-cdef-0123-456789abcde}',
            ] as $value
        ) {
            $this->assertRefusal(self::NOT_STRING, static fn () => $factory->createFromString($value));
        }

        foreach ([$refused, strtoupper($refused)] as $value) {
            $this->assertRefusal(
                sprintf('Invalid %s: "%s"', $kind, ReadableValue::ofIdentifier($value)),
                static fn () => $factory->createFromString($value),
            );
        }
    }

    /**
     * @param numeric-string $refusedInteger An integer that is a UUID the
     *     factory's class refuses
     */
    #[DataProvider('factoryAndIntegerProvider')]
    public function testCreateFromIntegerRefusals(
        UuidFactory $factory,
        string $kind,
        string $refusedInteger,
    ): void {
        // No int is a UUID of any version, so nothing else refused it first.
        foreach ([0, 1, PHP_INT_MAX] as $value) {
            $exception = $this->assertRefusal(
                sprintf('Invalid %s: %d', $kind, $value),
                static fn () => $factory->createFromInteger($value),
            );

            $this->assertNull($exception->getPrevious());
        }

        $previousMessages = [
            '0' => 'Invalid ',
            '9223372036854775807' => 'Invalid ',
            $refusedInteger => 'Invalid ',
            '340282366920938463463374607431768211455' => 'Invalid ',
            '340282366920938463463374607431768211456' => 'The integer must not be greater than',
            '9999999999999999999999999999999999999999' => 'The integer must not be greater than',
            '-1' => 'Invalid integer: "-1"',
            '-340282366920938463463374607431768211456' => 'Invalid integer: "-340282366920938463463374607431768211456"',
        ];

        foreach ($previousMessages as $value => $previousMessage) {
            $value = (string) $value;

            $exception = $this->assertRefusal(
                sprintf('Invalid %s: %s', $kind, $value),
                static fn () => $factory->createFromInteger($value),
            );

            $previous = $exception->getPrevious();

            $this->assertInstanceOf(InvalidArgument::class, $previous, $value);
            $this->assertStringStartsWith($previousMessage, $previous->getMessage(), $value);
        }

        foreach (['', 'foobar', '+1', '01', '1.0', '1e3', ' 1', "1\n", '0x1f', '-', '-01'] as $value) {
            $exception = $this->assertRefusal(
                sprintf('Invalid integer: "%s"', ReadableValue::ofString($value)),
                /** @phpstan-ignore argument.type (the factory must refuse a string that is not an integer) */
                static fn () => $factory->createFromInteger($value),
            );

            $this->assertNull($exception->getPrevious(), $value);
        }
    }

    /**
     * @return iterable<string, array{UuidFactory, string, non-empty-string}>
     */
    public static function factoryProvider(): iterable
    {
        foreach (self::factories() as $name => [$factory, $kind, $refused]) {
            yield $name => [$factory, $kind, $refused];
        }
    }

    /**
     * @return iterable<string, array{UuidFactory, string, numeric-string}>
     */
    public static function factoryAndIntegerProvider(): iterable
    {
        foreach (self::factories() as $name => [$factory, $kind, , $refusedInteger]) {
            yield $name => [$factory, $kind, $refusedInteger];
        }
    }

    /**
     * @return iterable<string, array{UuidFactory, string, non-empty-string, numeric-string}>
     */
    private static function factories(): iterable
    {
        // Each value is a UUID of another version, or has a variant that the
        // class does not accept. Each integer is the same value.
        yield 'version 1' => [
            new UuidV1Factory(),
            'version 1 UUID',
            'ffffffff-ffff-2fff-8fff-ffffffffffff',
            '340282366920937481203075720013315833855',
        ];
        yield 'version 2' => [
            new UuidV2Factory(),
            'version 2 UUID',
            'ffffffff-ffff-3fff-8fff-ffffffffffff',
            '340282366920937556760939445927639252991',
        ];
        yield 'version 3' => [
            new UuidV3Factory(),
            'version 3 UUID',
            'ffffffff-ffff-4fff-8fff-ffffffffffff',
            '340282366920937632318803171841962672127',
        ];
        yield 'version 4' => [
            new UuidV4Factory(),
            'version 4 UUID',
            'ffffffff-ffff-5fff-8fff-ffffffffffff',
            '340282366920937707876666897756286091263',
        ];
        yield 'version 5' => [
            new UuidV5Factory(),
            'version 5 UUID',
            'ffffffff-ffff-6fff-8fff-ffffffffffff',
            '340282366920937783434530623670609510399',
        ];
        yield 'version 6' => [
            new UuidV6Factory(),
            'version 6 UUID',
            'ffffffff-ffff-7fff-8fff-ffffffffffff',
            '340282366920937858992394349584932929535',
        ];
        yield 'version 7' => [
            new UuidV7Factory(),
            'version 7 UUID',
            'ffffffff-ffff-8fff-8fff-ffffffffffff',
            '340282366920937934550258075499256348671',
        ];
        yield 'version 8' => [
            new UuidV8Factory(),
            'version 8 UUID',
            'ffffffff-ffff-8fff-cfff-ffffffffffff',
            '340282366920937934554869761517683736575',
        ];
        yield 'Microsoft GUID' => [
            new MicrosoftGuidFactory(),
            'Microsoft GUID',
            'ffffffff-ffff-ffff-efff-ffffffffffff',
            '340282366920938463462221685927161364479',
        ];
    }

    /**
     * @param callable(): mixed $create
     */
    private function assertRefusal(string $message, callable $create): InvalidArgument
    {
        try {
            $create();
        } catch (InvalidArgument $exception) {
            $this->assertSame($message, $exception->getMessage());

            return $exception;
        }

        $this->fail(sprintf('Expected the refusal "%s"', $message));
    }
}
