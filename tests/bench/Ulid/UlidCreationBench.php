<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Ulid;

use Generator;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Ulid\UlidFactory;
use Ramsey\Identifier\Uuid\UuidV7;

use function hex2bin;

/**
 * Measures the creation of a ULID from an existing value
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(5000)]
#[Warmup(500)]
final class UlidCreationBench
{
    private UlidFactory $factory;
    private UuidV7 $uuid;

    /**
     * @var non-empty-string
     */
    private string $bytes;

    /**
     * @return Generator<string, array{string: non-empty-string}>
     */
    public function provideStrings(): Generator
    {
        yield 'uppercase' => ['string' => Fixtures::ULID];
        yield 'lowercase' => ['string' => Fixtures::ULID_LOWERCASE];
        yield 'with I, L, and O' => ['string' => Fixtures::ULID_WITH_I_L_AND_O];
        yield 'nil' => ['string' => Fixtures::ULID_NIL];
        yield 'max' => ['string' => Fixtures::ULID_MAX];
    }

    /**
     * @return Generator<string, array{string: non-empty-string}>
     */
    public function provideInvalidStrings(): Generator
    {
        yield 'invalid character' => ['string' => Fixtures::ULID_WITH_INVALID_CHARACTER];
        yield 'invalid length' => ['string' => Fixtures::ULID_WITH_INVALID_LENGTH];
    }

    /**
     * @return Generator<string, array{integer: int<0, max> | numeric-string}>
     */
    public function provideIntegers(): Generator
    {
        yield 'small integer' => ['integer' => Fixtures::INTEGER_SMALL];
        yield '64-bit decimal string' => ['integer' => Fixtures::INTEGER_64_BIT];
        yield '128-bit decimal string' => ['integer' => Fixtures::ULID_INTEGER];
    }

    public function setUp(): void
    {
        $this->factory = new UlidFactory();
        $this->uuid = new UuidV7(Fixtures::UUID_V7);

        /** @var non-empty-string $bytes */
        $bytes = hex2bin(Fixtures::ULID_HEXADECIMAL);
        $this->bytes = $bytes;
    }

    /**
     * @param array{string: non-empty-string} $params
     */
    #[ParamProviders('provideStrings')]
    public function benchFromString(array $params): void
    {
        $this->factory->createFromString($params['string']);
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

    public function benchFromHexadecimal(): void
    {
        $this->factory->createFromHexadecimal(Fixtures::ULID_HEXADECIMAL);
    }

    public function benchFromBytes(): void
    {
        $this->factory->createFromBytes($this->bytes);
    }

    /**
     * @param array{integer: int<0, max> | numeric-string} $params
     */
    #[ParamProviders('provideIntegers')]
    public function benchFromInteger(array $params): void
    {
        $this->factory->createFromInteger($params['integer']);
    }

    public function benchFromUuid(): void
    {
        $this->factory->createFromUuid($this->uuid);
    }

    public function benchFromStringThenToBytes(): void
    {
        $this->factory->createFromString(Fixtures::ULID)->toBytes();
    }

    public function benchFromBytesThenToString(): void
    {
        $this->factory->createFromBytes($this->bytes)->toString();
    }
}
