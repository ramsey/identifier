<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Uuid;

use DateTimeImmutable;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Service\Dce\SystemDce;
use Ramsey\Identifier\Uuid\DceDomain;
use Ramsey\Identifier\Uuid\UuidV1Factory;
use Ramsey\Identifier\Uuid\UuidV2Factory;
use Ramsey\Identifier\Uuid\UuidV6Factory;
use Ramsey\Identifier\Uuid\UuidV7Factory;

/**
 * Measures the creation of a time-based UUID from values the caller passes
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(5000)]
#[Warmup(500)]
final class UuidTimeBasedGenerationBench
{
    /**
     * The number of date-times in the list, which is a power of two so that
     * the position in the list can wrap with a bit mask
     */
    private const int DATE_TIMES = 1024;

    private const int ORG_ID = 1234;

    private UuidV1Factory $v1Factory;
    private UuidV2Factory $v2Factory;
    private UuidV2Factory $v2FactoryWithOrg;
    private UuidV6Factory $v6Factory;
    private UuidV7Factory $v7Factory;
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
        $this->v1Factory = new UuidV1Factory();
        $this->v2Factory = new UuidV2Factory();
        $this->v2FactoryWithOrg = new UuidV2Factory(dce: new SystemDce(orgId: self::ORG_ID));
        $this->v6Factory = new UuidV6Factory();
        $this->v7Factory = new UuidV7Factory();
        $this->dateTime = new DateTimeImmutable(Fixtures::DATE_TIME);

        for ($i = 0; $i < self::DATE_TIMES; $i++) {
            $this->dateTimes[] = $this->dateTime->modify("+$i milliseconds");
        }
    }

    public function benchV1WithANode(): void
    {
        $this->v1Factory->create(node: Fixtures::NODE);
    }

    public function benchV1WithAClockSequence(): void
    {
        $this->v1Factory->create(clockSequence: Fixtures::CLOCK_SEQUENCE);
    }

    public function benchV1WithADateTime(): void
    {
        $this->v1Factory->create(dateTime: $this->dateTime);
    }

    public function benchV1WithANodeAClockSequenceAndADateTime(): void
    {
        $this->v1Factory->create(Fixtures::NODE, Fixtures::CLOCK_SEQUENCE, $this->dateTime);
    }

    public function benchV6WithANode(): void
    {
        $this->v6Factory->create(node: Fixtures::NODE);
    }

    public function benchV6WithAClockSequence(): void
    {
        $this->v6Factory->create(clockSequence: Fixtures::CLOCK_SEQUENCE);
    }

    public function benchV6WithADateTime(): void
    {
        $this->v6Factory->create(dateTime: $this->dateTime);
    }

    public function benchV6WithANodeAClockSequenceAndADateTime(): void
    {
        $this->v6Factory->create(Fixtures::NODE, Fixtures::CLOCK_SEQUENCE, $this->dateTime);
    }

    public function benchV2ForAPerson(): void
    {
        $this->v2Factory->create(DceDomain::Person);
    }

    public function benchV2ForAGroup(): void
    {
        $this->v2Factory->create(DceDomain::Group);
    }

    public function benchV2ForAnOrg(): void
    {
        $this->v2FactoryWithOrg->create(DceDomain::Org);
    }

    public function benchV7WithTheSameDateTime(): void
    {
        $this->v7Factory->create($this->dateTime);
    }

    public function benchV7WithANewDateTime(): void
    {
        $this->v7Factory->create($this->dateTimes[$this->position++ & self::DATE_TIMES - 1]);
    }
}
