<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Snowflake;

use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Exception\InvalidArgument;
use Ramsey\Identifier\Snowflake\DiscordSnowflakeFactory;
use Ramsey\Identifier\Snowflake\TwitterSnowflakeFactory;

use function hex2bin;

/**
 * Measures the creation of a Snowflake from an existing value
 *
 * The value that is greater than the largest native integer goes through the
 * Discord factory, since a Twitter Snowflake has 63 bits.
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(5000)]
#[Warmup(500)]
final class SnowflakeCreationBench
{
    private TwitterSnowflakeFactory $factory;
    private DiscordSnowflakeFactory $discordFactory;
    /**
     * @var non-empty-string
     */
    private string $bytes;

    public function setUp(): void
    {
        $this->factory = new TwitterSnowflakeFactory(1);
        $this->discordFactory = new DiscordSnowflakeFactory(1, 1);

        /** @var non-empty-string $bytes */
        $bytes = hex2bin(Fixtures::SNOWFLAKE_HEXADECIMAL);
        $this->bytes = $bytes;
    }

    public function benchFromString(): void
    {
        $this->factory->createFromString(Fixtures::SNOWFLAKE);
    }

    public function benchFromAStringBeyondTheNativeInteger(): void
    {
        $this->discordFactory->createFromString(Fixtures::SNOWFLAKE_BEYOND_NATIVE_INTEGER);
    }

    public function benchFromAStringThatIsOutOfRange(): void
    {
        try {
            $this->factory->createFromString(Fixtures::SNOWFLAKE_OUT_OF_RANGE);
        } catch (InvalidArgument) {
        }
    }

    public function benchFromInteger(): void
    {
        $this->factory->createFromInteger(Fixtures::SNOWFLAKE_INTEGER);
    }

    public function benchFromHexadecimal(): void
    {
        $this->factory->createFromHexadecimal(Fixtures::SNOWFLAKE_HEXADECIMAL);
    }

    public function benchFromBytes(): void
    {
        $this->factory->createFromBytes($this->bytes);
    }
}
