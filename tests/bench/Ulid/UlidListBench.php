<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Ulid;

use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Ulid\Ulid;
use Ramsey\Identifier\Ulid\UlidFactory;

/**
 * Measures the creation and the conversion of 100 ULIDs in a row, each with
 * another value
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(500)]
#[Warmup(50)]
final class UlidListBench
{
    private const int LIST_SIZE = 100;

    private UlidFactory $factory;

    /**
     * @var non-empty-list<non-empty-string>
     */
    private array $bytes;

    /**
     * @var list<non-empty-string>
     */
    private array $strings = [];

    /**
     * @var list<Ulid>
     */
    private array $ulidsFromStrings = [];

    /**
     * @var list<Ulid>
     */
    private array $ulidsFromBytes = [];

    public function setUp(): void
    {
        $this->factory = new UlidFactory();
        $this->bytes = Fixtures::listOfBytes(self::LIST_SIZE);

        foreach ($this->bytes as $bytes) {
            $ulid = new Ulid($bytes);
            $string = $ulid->toString();

            $this->strings[] = $string;
            $this->ulidsFromStrings[] = new Ulid($string);
            $this->ulidsFromBytes[] = $ulid;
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
        foreach ($this->ulidsFromBytes as $ulid) {
            $ulid->toString();
        }
    }

    public function benchToBytes100(): void
    {
        foreach ($this->ulidsFromStrings as $ulid) {
            $ulid->toBytes();
        }
    }
}
