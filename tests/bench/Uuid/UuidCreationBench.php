<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Uuid;

use Generator;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\UuidV4Factory;

/**
 * Measures the creation of a UUID from an existing value, through the general
 * factory and through the factory of one version
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(5000)]
#[Warmup(500)]
final class UuidCreationBench
{
    private UuidFactory $factory;
    private UuidV4Factory $v4Factory;

    /**
     * @var non-empty-string
     */
    private string $bytes;

    /**
     * @var non-empty-string
     */
    private string $hexadecimal;

    /**
     * @return Generator<string, array{string: non-empty-string}>
     */
    public function provideStrings(): Generator
    {
        yield 'lowercase' => ['string' => Fixtures::UUID_V4];
        yield 'uppercase' => ['string' => Fixtures::UUID_V4_UPPERCASE];
        yield 'mixed case' => ['string' => Fixtures::UUID_V4_MIXED_CASE];
    }

    /**
     * @return Generator<string, array{string: non-empty-string}>
     */
    public function provideStringsNilAndMax(): Generator
    {
        yield from $this->provideStrings();
        yield 'nil' => ['string' => Fixtures::UUID_NIL];
        yield 'max' => ['string' => Fixtures::UUID_MAX];
    }

    /**
     * @return Generator<string, array{string: non-empty-string}>
     */
    public function provideInvalidStrings(): Generator
    {
        yield 'invalid character' => ['string' => Fixtures::UUID_WITH_INVALID_CHARACTER];
        yield 'invalid length' => ['string' => Fixtures::UUID_WITH_INVALID_LENGTH];
    }

    /**
     * @return Generator<string, array{string: non-empty-string}>
     */
    public function provideInvalidStringsAndAnotherVersion(): Generator
    {
        yield from $this->provideInvalidStrings();
        yield 'another version' => ['string' => Fixtures::UUID_V7];
    }

    /**
     * @return Generator<string, array{integer: int<0, max> | numeric-string}>
     */
    public function provideIntegers(): Generator
    {
        yield 'small integer' => ['integer' => Fixtures::INTEGER_SMALL];
        yield '64-bit decimal string' => ['integer' => Fixtures::INTEGER_64_BIT];
        yield '128-bit decimal string' => ['integer' => Fixtures::UUID_V4_INTEGER];
    }

    public function setUp(): void
    {
        $this->factory = new UuidFactory();
        $this->v4Factory = new UuidV4Factory();
        $this->bytes = Fixtures::bytes(Fixtures::UUID_V4);
        $this->hexadecimal = Fixtures::hexadecimal(Fixtures::UUID_V4);
    }

    /**
     * @param array{string: non-empty-string} $params
     */
    #[ParamProviders('provideStringsNilAndMax')]
    public function benchFromString(array $params): void
    {
        $this->factory->createFromString($params['string']);
    }

    /**
     * @param array{string: non-empty-string} $params
     */
    #[ParamProviders('provideStrings')]
    public function benchFromStringThroughTheV4Factory(array $params): void
    {
        $this->v4Factory->createFromString($params['string']);
    }

    /**
     * @param array{string: non-empty-string} $params
     */
    #[ParamProviders('provideInvalidStrings')]
    public function benchFromAnInvalidString(array $params): void
    {
        try {
            $this->factory->createFromString($params['string']);
        } catch (InvalidArgument) {
        }
    }

    /**
     * @param array{string: non-empty-string} $params
     */
    #[ParamProviders('provideInvalidStringsAndAnotherVersion')]
    public function benchFromAnInvalidStringThroughTheV4Factory(array $params): void
    {
        try {
            $this->v4Factory->createFromString($params['string']);
        } catch (InvalidArgument) {
        }
    }

    public function benchFromHexadecimal(): void
    {
        $this->factory->createFromHexadecimal($this->hexadecimal);
    }

    public function benchFromHexadecimalThroughTheV4Factory(): void
    {
        $this->v4Factory->createFromHexadecimal($this->hexadecimal);
    }

    public function benchFromBytes(): void
    {
        $this->factory->createFromBytes($this->bytes);
    }

    public function benchFromBytesThroughTheV4Factory(): void
    {
        $this->v4Factory->createFromBytes($this->bytes);
    }

    /**
     * @param array{integer: int<0, max> | numeric-string} $params
     */
    #[ParamProviders('provideIntegers')]
    public function benchFromInteger(array $params): void
    {
        $this->factory->createFromInteger($params['integer']);
    }

    public function benchFromIntegerThroughTheV4Factory(): void
    {
        $this->v4Factory->createFromInteger(Fixtures::UUID_V4_INTEGER);
    }

    public function benchFromStringThenToBytes(): void
    {
        $this->factory->createFromString(Fixtures::UUID_V4)->toBytes();
    }

    public function benchFromStringThenToBytesThroughTheV4Factory(): void
    {
        $this->v4Factory->createFromString(Fixtures::UUID_V4)->toBytes();
    }

    public function benchFromBytesThenToString(): void
    {
        $this->factory->createFromBytes($this->bytes)->toString();
    }

    public function benchFromBytesThenToStringThroughTheV4Factory(): void
    {
        $this->v4Factory->createFromBytes($this->bytes)->toString();
    }

    public function benchFromStringThenGetVersion(): void
    {
        $this->factory->createFromString(Fixtures::UUID_V4)->getVersion();
    }

    public function benchFromStringThenToTypedUuid(): void
    {
        $this->factory->createFromString(Fixtures::UUID_V4)->toTypedUuid();
    }
}
