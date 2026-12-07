<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Uuid;

use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Uuid\UntypedUuid;
use Ramsey\Identifier\Uuid\UuidFactory;

/**
 * Measures the creation and the conversion of 100 UUIDs in a row, each with
 * another value
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(500)]
#[Warmup(50)]
final class UuidListBench
{
    private const int LIST_SIZE = 100;

    private UuidFactory $factory;

    /**
     * @var non-empty-list<non-empty-string>
     */
    private array $strings;

    /**
     * @var list<non-empty-string>
     */
    private array $bytes = [];

    /**
     * @var list<UntypedUuid>
     */
    private array $uuidsFromStrings = [];

    /**
     * @var list<UntypedUuid>
     */
    private array $uuidsFromBytes = [];

    public function setUp(): void
    {
        $this->factory = new UuidFactory();
        $this->strings = Fixtures::listOfUuidStrings(self::LIST_SIZE);

        foreach ($this->strings as $string) {
            $bytes = Fixtures::bytes($string);

            $this->bytes[] = $bytes;
            $this->uuidsFromStrings[] = $this->factory->createFromString($string);
            $this->uuidsFromBytes[] = $this->factory->createFromBytes($bytes);
        }
    }

    public function benchFromString100(): void
    {
        foreach ($this->strings as $string) {
            $this->factory->createFromString($string);
        }
    }

    public function benchFromBytes100(): void
    {
        foreach ($this->bytes as $bytes) {
            $this->factory->createFromBytes($bytes);
        }
    }

    public function benchToString100(): void
    {
        foreach ($this->uuidsFromBytes as $uuid) {
            $uuid->toString();
        }
    }

    public function benchToBytes100(): void
    {
        foreach ($this->uuidsFromStrings as $uuid) {
            $uuid->toBytes();
        }
    }
}
