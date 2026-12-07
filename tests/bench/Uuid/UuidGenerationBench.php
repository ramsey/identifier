<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Uuid;

use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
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
 * Measures the creation of a new UUID of each version, through the factory of
 * that version and through the general factory
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(5000)]
#[Warmup(500)]
final class UuidGenerationBench
{
    private const string NAME = 'example.com';

    private UuidFactory $factory;
    private MicrosoftGuidFactory $guidFactory;
    private UuidV1Factory $v1Factory;
    private UuidV2Factory $v2Factory;
    private UuidV3Factory $v3Factory;
    private UuidV4Factory $v4Factory;
    private UuidV5Factory $v5Factory;
    private UuidV6Factory $v6Factory;
    private UuidV7Factory $v7Factory;
    private UuidV8Factory $v8Factory;

    /**
     * @var non-empty-string
     */
    private string $bytes;

    public function setUp(): void
    {
        $this->factory = new UuidFactory();
        $this->guidFactory = new MicrosoftGuidFactory();
        $this->v1Factory = new UuidV1Factory();
        $this->v2Factory = new UuidV2Factory();
        $this->v3Factory = new UuidV3Factory();
        $this->v4Factory = new UuidV4Factory();
        $this->v5Factory = new UuidV5Factory();
        $this->v6Factory = new UuidV6Factory();
        $this->v7Factory = new UuidV7Factory();
        $this->v8Factory = new UuidV8Factory();
        $this->bytes = Fixtures::bytes(Fixtures::UUID_V8);
    }

    public function benchV1(): void
    {
        $this->v1Factory->create();
    }

    public function benchV2(): void
    {
        $this->v2Factory->create();
    }

    public function benchV3(): void
    {
        $this->v3Factory->create(NamespaceId::Dns, self::NAME);
    }

    public function benchV4(): void
    {
        $this->v4Factory->create();
    }

    public function benchV5(): void
    {
        $this->v5Factory->create(NamespaceId::Dns, self::NAME);
    }

    public function benchV6(): void
    {
        $this->v6Factory->create();
    }

    public function benchV7(): void
    {
        $this->v7Factory->create();
    }

    public function benchV8(): void
    {
        $this->v8Factory->create($this->bytes);
    }

    public function benchMicrosoftGuid(): void
    {
        $this->guidFactory->create();
    }

    public function benchV1ThroughTheGeneralFactory(): void
    {
        $this->factory->v1();
    }

    public function benchV2ThroughTheGeneralFactory(): void
    {
        $this->factory->v2();
    }

    public function benchV3ThroughTheGeneralFactory(): void
    {
        $this->factory->v3(NamespaceId::Dns, self::NAME);
    }

    public function benchV4ThroughTheGeneralFactory(): void
    {
        $this->factory->v4();
    }

    public function benchV5ThroughTheGeneralFactory(): void
    {
        $this->factory->v5(NamespaceId::Dns, self::NAME);
    }

    public function benchV6ThroughTheGeneralFactory(): void
    {
        $this->factory->v6();
    }

    public function benchV7ThroughTheGeneralFactory(): void
    {
        $this->factory->v7();
    }

    public function benchV8ThroughTheGeneralFactory(): void
    {
        $this->factory->v8($this->bytes);
    }

    public function benchV4ThenToString(): void
    {
        $this->v4Factory->create()->toString();
    }

    public function benchV4ThenToBytes(): void
    {
        $this->v4Factory->create()->toBytes();
    }

    public function benchV7ThenToString(): void
    {
        $this->v7Factory->create()->toString();
    }

    public function benchV7ThenToBytes(): void
    {
        $this->v7Factory->create()->toBytes();
    }
}
