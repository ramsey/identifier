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
use Ramsey\Identifier\NodeBasedUuid;
use Ramsey\Identifier\TimeBasedUuid;
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\UntypedUuid;
use Ramsey\Identifier\Uuid\UuidV1;
use Ramsey\Identifier\Uuid\UuidV2;
use Ramsey\Identifier\Uuid\UuidV4;
use Ramsey\Identifier\Uuid\UuidV6;
use Ramsey\Identifier\Uuid\UuidV7;

/**
 * Measures reading a field of a UUID, on an object of the version's own class
 * and on an untyped object
 *
 * An untyped object keeps its version, its variant, and its typed object after
 * the first read, so the untyped sets time a read of the kept value.
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(20000)]
#[Warmup(2000)]
final class UuidFieldsBench
{
    private Uuid $uuid;
    private NodeBasedUuid $nodeBasedUuid;
    private TimeBasedUuid $timeBasedUuid;

    /**
     * @return Generator<string, array{typed: bool}>
     */
    public function provideKinds(): Generator
    {
        yield 'typed' => ['typed' => true];
        yield 'untyped' => ['typed' => false];
    }

    /**
     * @return Generator<string, array{class: class-string<Uuid>, string: non-empty-string}>
     */
    public function provideTimeBasedVersions(): Generator
    {
        yield 'version 1' => ['class' => UuidV1::class, 'string' => Fixtures::UUID_V1];
        yield 'version 2' => ['class' => UuidV2::class, 'string' => Fixtures::UUID_V2];
        yield 'version 6' => ['class' => UuidV6::class, 'string' => Fixtures::UUID_V6];
        yield 'version 7' => ['class' => UuidV7::class, 'string' => Fixtures::UUID_V7];
    }

    /**
     * @return Generator<string, array{class: class-string<Uuid>, string: non-empty-string}>
     */
    public function provideVersion1(): Generator
    {
        yield 'version 1' => ['class' => UuidV1::class, 'string' => Fixtures::UUID_V1];
    }

    /**
     * @return Generator<string, array{class: class-string<Uuid>, string: non-empty-string}>
     */
    public function provideVersion4(): Generator
    {
        yield 'version 4' => ['class' => UuidV4::class, 'string' => Fixtures::UUID_V4];
    }

    /**
     * @return Generator<string, array{form: 'bytes' | 'hexadecimal' | 'string'}>
     */
    public function provideStoredForms(): Generator
    {
        yield 'stored as a string' => ['form' => 'string'];
        yield 'stored as hexadecimal' => ['form' => 'hexadecimal'];
        yield 'stored as bytes' => ['form' => 'bytes'];
    }

    /**
     * @return Generator<string, array{form: 'bytes' | 'string'}>
     */
    public function provideStringAndBytes(): Generator
    {
        yield 'stored as a string' => ['form' => 'string'];
        yield 'stored as bytes' => ['form' => 'bytes'];
    }

    /**
     * @param array{
     *     typed: bool,
     *     class: class-string<UuidV1 | UuidV2 | UuidV4 | UuidV6 | UuidV7>,
     *     string: non-empty-string,
     *     form: 'bytes' | 'hexadecimal' | 'string',
     * } $params
     */
    public function setUp(array $params): void
    {
        $value = match ($params['form']) {
            'string' => $params['string'],
            'hexadecimal' => Fixtures::hexadecimal($params['string']),
            'bytes' => Fixtures::bytes($params['string']),
        };

        $this->uuid = $params['typed'] ? new $params['class']($value) : new UntypedUuid($value);

        if ($this->uuid instanceof NodeBasedUuid) {
            $this->nodeBasedUuid = $this->uuid;
        }

        if ($this->uuid instanceof TimeBasedUuid) {
            $this->timeBasedUuid = $this->uuid;
        }
    }

    #[ParamProviders(['provideKinds', 'provideTimeBasedVersions', 'provideStringAndBytes'])]
    #[Revs(5000)]
    #[Warmup(500)]
    public function benchGetDateTime(): void
    {
        $this->timeBasedUuid->getDateTime();
    }

    #[ParamProviders(['provideKinds', 'provideVersion1', 'provideStoredForms'])]
    public function benchGetNode(): void
    {
        $this->nodeBasedUuid->getNode();
    }

    #[ParamProviders(['provideKinds', 'provideVersion4', 'provideStringAndBytes'])]
    public function benchGetVersion(): void
    {
        $this->uuid->getVersion();
    }

    #[ParamProviders(['provideKinds', 'provideVersion4', 'provideStringAndBytes'])]
    public function benchGetVariant(): void
    {
        $this->uuid->getVariant();
    }
}
