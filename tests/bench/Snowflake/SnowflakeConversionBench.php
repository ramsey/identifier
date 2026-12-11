<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Snowflake;

use Generator;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Snowflake;
use Ramsey\Identifier\Snowflake\DiscordSnowflake;

use function json_encode;
use function serialize;
use function unserialize;

/**
 * Measures each conversion of a Snowflake object, the reading of its date, and
 * its comparison with another Snowflake
 *
 * The object is a Discord Snowflake, which has all 64 bits, so that one class
 * serves a value that fits a native integer and one that does not.
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[ParamProviders('provideValues')]
#[Revs(20000)]
#[Warmup(2000)]
final class SnowflakeConversionBench
{
    private Snowflake $snowflake;
    private DiscordSnowflake $equal;
    private DiscordSnowflake $greater;
    private string $serialized;

    /**
     * @return Generator<string, array{value: int<0, max> | numeric-string, greater: int<0, max> | numeric-string}>
     */
    public function provideValues(): Generator
    {
        yield 'made from an integer' => [
            'value' => Fixtures::SNOWFLAKE_INTEGER,
            'greater' => Fixtures::SNOWFLAKE_GREATER_INTEGER,
        ];

        yield 'made from a string' => [
            'value' => Fixtures::SNOWFLAKE,
            'greater' => Fixtures::SNOWFLAKE_GREATER,
        ];

        yield 'beyond the native integer' => [
            'value' => Fixtures::SNOWFLAKE_BEYOND_NATIVE_INTEGER,
            'greater' => Fixtures::INTEGER_64_BIT,
        ];
    }

    /**
     * @param array{value: int<0, max> | numeric-string, greater: int<0, max> | numeric-string} $params
     */
    public function setUp(array $params): void
    {
        $this->snowflake = new DiscordSnowflake($params['value']);
        $this->equal = new DiscordSnowflake($params['value']);
        $this->greater = new DiscordSnowflake($params['greater']);
        $this->serialized = serialize($this->snowflake);
    }

    public function benchToString(): void
    {
        $this->snowflake->toString();
    }

    public function benchToInteger(): void
    {
        $this->snowflake->toInteger();
    }

    public function benchToBytes(): void
    {
        $this->snowflake->toBytes();
    }

    public function benchToHexadecimal(): void
    {
        $this->snowflake->toHexadecimal();
    }

    #[Revs(5000)]
    #[Warmup(500)]
    public function benchGetDateTime(): void
    {
        $this->snowflake->getDateTime();
    }

    public function benchStringCast(): void
    {
        (string) $this->snowflake;
    }

    public function benchJsonEncode(): void
    {
        json_encode($this->snowflake);
    }

    public function benchSerialize(): void
    {
        serialize($this->snowflake);
    }

    public function benchUnserialize(): void
    {
        unserialize($this->serialized);
    }

    public function benchEqualsAnEqualValue(): void
    {
        $this->snowflake->equals($this->equal);
    }

    public function benchEqualsAnotherValue(): void
    {
        $this->snowflake->equals($this->greater);
    }

    public function benchCompareTo(): void
    {
        $this->snowflake->compareTo($this->greater);
    }
}
