<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Snowflake;

use Generator;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Identifier\Snowflake\DiscordSnowflakeFactory;
use Ramsey\Identifier\Snowflake\Epoch;
use Ramsey\Identifier\Snowflake\GenericSnowflakeFactory;
use Ramsey\Identifier\Snowflake\InstagramSnowflakeFactory;
use Ramsey\Identifier\Snowflake\MastodonSnowflakeFactory;
use Ramsey\Identifier\Snowflake\TwitterSnowflakeFactory;
use Ramsey\Identifier\SnowflakeFactory;

/**
 * Measures the creation of a new Snowflake with each factory, one at a time and
 * 10,000 in a row
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[ParamProviders('provideFactories')]
#[Revs(5000)]
#[Warmup(500)]
final class SnowflakeGenerationBench
{
    private SnowflakeFactory $factory;

    /**
     * @return Generator<string, array{factory: string}>
     */
    public function provideFactories(): Generator
    {
        yield 'Twitter' => ['factory' => 'Twitter'];
        yield 'Discord' => ['factory' => 'Discord'];
        yield 'Instagram' => ['factory' => 'Instagram'];
        yield 'Mastodon' => ['factory' => 'Mastodon'];
        yield 'Mastodon with a table name' => ['factory' => 'Mastodon with a table name'];
        yield 'Generic' => ['factory' => 'Generic'];
    }

    /**
     * @param array{factory: string} $params
     */
    public function setUp(array $params): void
    {
        $this->factory = match ($params['factory']) {
            'Twitter' => new TwitterSnowflakeFactory(1),
            'Discord' => new DiscordSnowflakeFactory(1, 1),
            'Instagram' => new InstagramSnowflakeFactory(1),
            'Mastodon' => new MastodonSnowflakeFactory(),
            'Mastodon with a table name' => new MastodonSnowflakeFactory('statuses'),
            default => new GenericSnowflakeFactory(1, Epoch::Unix),
        };
    }

    public function benchCreate(): void
    {
        $this->factory->create();
    }

    #[Revs(5)]
    #[Warmup(1)]
    public function benchCreate10000(): void
    {
        for ($i = 0; $i < 10000; $i++) {
            $this->factory->create();
        }
    }
}
