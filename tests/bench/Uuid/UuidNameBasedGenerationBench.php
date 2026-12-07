<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Uuid;

use Generator;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\NamespaceId;
use Ramsey\Identifier\Uuid\UuidFactory;
use Ramsey\Identifier\Uuid\UuidV3Factory;
use Ramsey\Identifier\Uuid\UuidV5Factory;

use function str_repeat;

/**
 * Measures the creation of a name-based UUID for each length of name and each
 * kind of namespace
 *
 * A namespace given as a string goes through UuidFactory, the one factory that
 * accepts a string. It makes a UUID from the string and then calls the factory
 * of the version, so those subjects time both.
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[ParamProviders('provideNameLengths')]
#[Revs(5000)]
#[Warmup(500)]
final class UuidNameBasedGenerationBench
{
    private UuidFactory $factory;
    private UuidV3Factory $v3Factory;
    private UuidV5Factory $v5Factory;
    private Uuid $namespace;
    private string $namespaceString;
    private string $name;

    /**
     * @return Generator<string, array{length: int<1, max>}>
     */
    public function provideNameLengths(): Generator
    {
        yield 'name of 10 bytes' => ['length' => 10];
        yield 'name of 100 bytes' => ['length' => 100];
        yield 'name of 10,000 bytes' => ['length' => 10000];
    }

    /**
     * @param array{length: int<1, max>} $params
     */
    public function setUp(array $params): void
    {
        $this->factory = new UuidFactory();
        $this->v3Factory = new UuidV3Factory();
        $this->v5Factory = new UuidV5Factory();
        $this->namespace = NamespaceId::Dns->uuid();
        $this->namespaceString = $this->namespace->toString();
        $this->name = str_repeat('a', $params['length']);
    }

    public function benchV3WithANamespaceId(): void
    {
        $this->v3Factory->create(NamespaceId::Dns, $this->name);
    }

    public function benchV3WithAUuid(): void
    {
        $this->v3Factory->create($this->namespace, $this->name);
    }

    public function benchV3WithAString(): void
    {
        $this->factory->v3($this->namespaceString, $this->name);
    }

    public function benchV5WithANamespaceId(): void
    {
        $this->v5Factory->create(NamespaceId::Dns, $this->name);
    }

    public function benchV5WithAUuid(): void
    {
        $this->v5Factory->create($this->namespace, $this->name);
    }

    public function benchV5WithAString(): void
    {
        $this->factory->v5($this->namespaceString, $this->name);
    }
}
