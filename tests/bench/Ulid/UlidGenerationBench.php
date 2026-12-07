<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Ulid;

use DateTimeImmutable;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Ulid\UlidFactory;

/**
 * Measures the creation of a new ULID
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(5000)]
#[Warmup(500)]
final class UlidGenerationBench
{
    /**
     * The number of date-times in the list, which is a power of two so that
     * the position in the list can wrap with a bit mask
     */
    private const int DATE_TIMES = 1024;

    private UlidFactory $factory;
    private DateTimeImmutable $dateTime;

    /**
     * Date-times one millisecond apart
     *
     * @var list<DateTimeImmutable>
     */
    private array $dateTimes = [];

    private int $position = 0;

    public function setUp(): void
    {
        $this->factory = new UlidFactory();
        $this->dateTime = new DateTimeImmutable(Fixtures::DATE_TIME);

        for ($i = 0; $i < self::DATE_TIMES; $i++) {
            $this->dateTimes[] = $this->dateTime->modify("+$i milliseconds");
        }
    }

    public function benchCreate(): void
    {
        $this->factory->create();
    }

    public function benchCreateThenToString(): void
    {
        $this->factory->create()->toString();
    }

    public function benchCreateThenToBytes(): void
    {
        $this->factory->create()->toBytes();
    }

    public function benchCreateFromTheSameDateTime(): void
    {
        $this->factory->createFromDateTime($this->dateTime);
    }

    public function benchCreateFromANewDateTime(): void
    {
        $this->factory->createFromDateTime($this->dateTimes[$this->position++ & self::DATE_TIMES - 1]);
    }
}
