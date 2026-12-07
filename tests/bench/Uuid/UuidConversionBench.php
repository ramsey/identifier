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
use Ramsey\Identifier\Uuid;
use Ramsey\Identifier\Uuid\MicrosoftGuid;
use Ramsey\Identifier\Uuid\UntypedUuid;
use Ramsey\Identifier\Uuid\UuidV4;

use function hex2bin;
use function json_encode;
use function serialize;
use function unserialize;

/**
 * Measures each conversion of a UUID object, for each class of object and each
 * form the object stores its value in
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[ParamProviders(['provideClasses', 'provideStoredForms'])]
#[Revs(20000)]
#[Warmup(2000)]
final class UuidConversionBench
{
    private Uuid $uuid;
    private string $serialized;

    /**
     * @return Generator<string, array{class: class-string<Uuid>, string: non-empty-string, bytes: non-empty-string}>
     */
    public function provideClasses(): Generator
    {
        yield 'UuidV4' => [
            'class' => UuidV4::class,
            'string' => Fixtures::UUID_V4,
            'bytes' => Fixtures::hexadecimal(Fixtures::UUID_V4),
        ];

        yield 'UntypedUuid' => [
            'class' => UntypedUuid::class,
            'string' => Fixtures::UUID_V4,
            'bytes' => Fixtures::hexadecimal(Fixtures::UUID_V4),
        ];

        yield 'MicrosoftGuid' => [
            'class' => MicrosoftGuid::class,
            'string' => Fixtures::GUID,
            'bytes' => Fixtures::GUID_BYTES_AS_HEXADECIMAL,
        ];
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
     * @param array{
     *     class: class-string<MicrosoftGuid | UntypedUuid | UuidV4>,
     *     string: non-empty-string,
     *     bytes: non-empty-string,
     *     form: 'bytes' | 'hexadecimal' | 'string',
     * } $params The bytes are in hexadecimal, since PHPBench stores the
     *     parameters of a run as text
     */
    public function setUp(array $params): void
    {
        /** @var non-empty-string $value */
        $value = match ($params['form']) {
            'string' => $params['string'],
            'hexadecimal' => Fixtures::hexadecimal($params['string']),
            'bytes' => hex2bin($params['bytes']),
        };

        $this->uuid = new $params['class']($value);
        $this->serialized = serialize($this->uuid);
    }

    public function benchToString(): void
    {
        $this->uuid->toString();
    }

    public function benchToBytes(): void
    {
        $this->uuid->toBytes();
    }

    public function benchToHexadecimal(): void
    {
        $this->uuid->toHexadecimal();
    }

    public function benchToInteger(): void
    {
        $this->uuid->toInteger();
    }

    public function benchToUrn(): void
    {
        $this->uuid->toUrn();
    }

    public function benchStringCast(): void
    {
        (string) $this->uuid;
    }

    public function benchJsonEncode(): void
    {
        json_encode($this->uuid);
    }

    public function benchSerialize(): void
    {
        serialize($this->uuid);
    }

    public function benchUnserialize(): void
    {
        unserialize($this->serialized);
    }
}
