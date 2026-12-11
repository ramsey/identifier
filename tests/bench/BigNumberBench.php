<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier;

use Brick\Math\Internal\Calculator\BcMathCalculator;
use Brick\Math\Internal\Calculator\GmpCalculator;
use Brick\Math\Internal\Calculator\NativeCalculator;
use Brick\Math\Internal\CalculatorRegistry;
use Generator;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Snowflake;
use Ramsey\Identifier\Snowflake\DiscordSnowflake;
use Ramsey\Identifier\Ulid\Ulid;
use Ramsey\Identifier\Ulid\UlidFactory;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\UuidV4;

use function extension_loaded;
use function hex2bin;

/**
 * Measures the operations that need arithmetic on numbers greater than a native
 * integer, with each extension that can do the arithmetic and with neither
 *
 * With neither GMP nor BCMath, the arithmetic is done in PHP.
 */
#[AfterMethods('tearDown')]
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[ParamProviders('provideArithmetic')]
#[Revs(5000)]
#[Warmup(500)]
final class BigNumberBench
{
    private UuidFactory $uuidFactory;
    private UlidFactory $ulidFactory;
    private UuidV4 $uuid;
    private Ulid $ulidFromString;
    private Ulid $ulidFromBytes;
    private Snowflake $snowflake;

    /**
     * @return Generator<string, array{arithmetic: 'BCMath' | 'GMP' | 'PHP'}>
     */
    public function provideArithmetic(): Generator
    {
        if (extension_loaded('gmp')) {
            yield 'with GMP' => ['arithmetic' => 'GMP'];
        }

        if (extension_loaded('bcmath')) {
            yield 'with BCMath' => ['arithmetic' => 'BCMath'];
        }

        yield 'with neither' => ['arithmetic' => 'PHP'];
    }

    /**
     * @param array{arithmetic: 'BCMath' | 'GMP' | 'PHP'} $params
     */
    public function setUp(array $params): void
    {
        CalculatorRegistry::set(match ($params['arithmetic']) {
            'GMP' => new GmpCalculator(),
            'BCMath' => new BcMathCalculator(),
            'PHP' => new NativeCalculator(),
        });

        /** @var non-empty-string $ulidBytes */
        $ulidBytes = hex2bin(Fixtures::ULID_HEXADECIMAL);

        $this->uuidFactory = new UuidFactory();
        $this->ulidFactory = new UlidFactory();
        $this->uuid = new UuidV4(Fixtures::bytes(Fixtures::UUID_V4));
        $this->ulidFromString = new Ulid(Fixtures::ULID);
        $this->ulidFromBytes = new Ulid($ulidBytes);
        $this->snowflake = new DiscordSnowflake(Fixtures::SNOWFLAKE_BEYOND_NATIVE_INTEGER);
    }

    public function tearDown(): void
    {
        CalculatorRegistry::set(null);
    }

    public function benchUuidToInteger(): void
    {
        $this->uuid->toInteger();
    }

    public function benchUuidFromInteger(): void
    {
        $this->uuidFactory->createFromInteger(Fixtures::UUID_V4_INTEGER);
    }

    public function benchUlidToString(): void
    {
        $this->ulidFromBytes->toString();
    }

    public function benchUlidToBytes(): void
    {
        $this->ulidFromString->toBytes();
    }

    public function benchUlidToInteger(): void
    {
        $this->ulidFromString->toInteger();
    }

    public function benchUlidFromInteger(): void
    {
        $this->ulidFactory->createFromInteger(Fixtures::ULID_INTEGER);
    }

    public function benchSnowflakeToHexadecimal(): void
    {
        $this->snowflake->toHexadecimal();
    }

    public function benchSnowflakeGetDateTime(): void
    {
        $this->snowflake->getDateTime();
    }
}
