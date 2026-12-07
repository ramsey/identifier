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
use Ramsey\Identifier\Ulid\Ulid;

use function hex2bin;
use function json_encode;
use function serialize;
use function unserialize;

/**
 * Measures each conversion of a ULID object and the reading of its date, for
 * each form the object stores its value in
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[ParamProviders('provideStoredForms')]
#[Revs(5000)]
#[Warmup(500)]
final class UlidConversionBench
{
    private Ulid $ulid;
    private string $serialized;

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
     * @param array{form: 'bytes' | 'hexadecimal' | 'string'} $params
     */
    public function setUp(array $params): void
    {
        /** @var non-empty-string $value */
        $value = match ($params['form']) {
            'string' => Fixtures::ULID,
            'hexadecimal' => Fixtures::ULID_HEXADECIMAL,
            'bytes' => hex2bin(Fixtures::ULID_HEXADECIMAL),
        };

        $this->ulid = new Ulid($value);
        $this->serialized = serialize($this->ulid);
    }

    public function benchToString(): void
    {
        $this->ulid->toString();
    }

    public function benchToBytes(): void
    {
        $this->ulid->toBytes();
    }

    public function benchToHexadecimal(): void
    {
        $this->ulid->toHexadecimal();
    }

    public function benchToInteger(): void
    {
        $this->ulid->toInteger();
    }

    public function benchToUuid(): void
    {
        $this->ulid->toUuid();
    }

    public function benchToUuidV7(): void
    {
        $this->ulid->toUuidV7();
    }

    public function benchGetDateTime(): void
    {
        $this->ulid->getDateTime();
    }

    public function benchStringCast(): void
    {
        (string) $this->ulid;
    }

    public function benchJsonEncode(): void
    {
        json_encode($this->ulid);
    }

    public function benchSerialize(): void
    {
        serialize($this->ulid);
    }

    public function benchUnserialize(): void
    {
        unserialize($this->serialized);
    }
}
