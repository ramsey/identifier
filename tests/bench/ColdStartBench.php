<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier;

use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Identifier\Snowflake\TwitterSnowflakeFactory;
use Ramsey\Identifier\Ulid\UlidFactory;
use Ramsey\Identifier\Uuid\MicrosoftGuidFactory;
use Ramsey\Identifier\Uuid\NamespaceId;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\UuidV1Factory;
use Ramsey\Identifier\Uuid\UuidV2Factory;
use Ramsey\Identifier\Uuid\UuidV3Factory;
use Ramsey\Identifier\Uuid\UuidV4Factory;
use Ramsey\Identifier\Uuid\UuidV5Factory;
use Ramsey\Identifier\Uuid\UuidV6Factory;
use Ramsey\Identifier\Uuid\UuidV7Factory;
use Ramsey\Identifier\Uuid\UuidV8Factory;

/**
 * Measures the first identifier a new process creates, which includes loading
 * the classes it needs
 *
 * Each iteration runs in a process of its own, with one revolution and no
 * warm-up, so nothing is loaded before the subject runs.
 *
 * With OPcache on, a new command-line process compiles each file and also
 * stores it, so these times are higher than those of a web request whose
 * files OPcache already holds.
 */
#[Iterations(20)]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(1)]
#[Warmup(0)]
final class ColdStartBench
{
    private const string NAME = 'example.com';

    /**
     * The 16 bytes of the UUID 01234567-89ab-8def-8123-456789abcdef, written
     * here so that the subject loads no class but those of the package
     */
    private const string V8_BYTES = "\x01\x23\x45\x67\x89\xab\x8d\xef\x81\x23\x45\x67\x89\xab\xcd\xef";

    public function benchGeneralFactoryAndV7(): void
    {
        (new UuidFactory())->v7();
    }

    public function benchV1(): void
    {
        (new UuidV1Factory())->create();
    }

    public function benchV2(): void
    {
        (new UuidV2Factory())->create();
    }

    public function benchV3(): void
    {
        (new UuidV3Factory())->create(NamespaceId::Dns, self::NAME);
    }

    public function benchV4(): void
    {
        (new UuidV4Factory())->create();
    }

    public function benchV5(): void
    {
        (new UuidV5Factory())->create(NamespaceId::Dns, self::NAME);
    }

    public function benchV6(): void
    {
        (new UuidV6Factory())->create();
    }

    public function benchV7(): void
    {
        (new UuidV7Factory())->create();
    }

    public function benchV8(): void
    {
        (new UuidV8Factory())->create(self::V8_BYTES);
    }

    public function benchMicrosoftGuid(): void
    {
        (new MicrosoftGuidFactory())->create();
    }

    public function benchUlid(): void
    {
        (new UlidFactory())->create();
    }

    public function benchTwitterSnowflake(): void
    {
        (new TwitterSnowflakeFactory(1))->create();
    }
}
