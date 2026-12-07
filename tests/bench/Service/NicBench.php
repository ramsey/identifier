<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier\Service;

use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;
use Ramsey\Bench\Identifier\Support\Fixtures;
use Ramsey\Identifier\Service\Nic\RandomNic;
use Ramsey\Identifier\Service\Nic\StaticNic;
use Ramsey\Identifier\Service\Nic\SystemNic;

/**
 * Measures reading the address of a network interface controller from each Nic
 * class, after the first read
 */
#[BeforeMethods('setUp')]
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(20000)]
#[Warmup(2000)]
final class NicBench
{
    private RandomNic $randomNic;
    private StaticNic $staticNic;
    private SystemNic $systemNic;

    public function setUp(): void
    {
        $this->randomNic = new RandomNic();
        $this->staticNic = new StaticNic(Fixtures::NODE);
        $this->systemNic = new SystemNic();
    }

    public function benchRandomNic(): string
    {
        return $this->randomNic->address();
    }

    public function benchStaticNic(): string
    {
        return $this->staticNic->address();
    }

    public function benchNewStaticNic(): string
    {
        return (new StaticNic(Fixtures::NODE))->address();
    }

    public function benchSystemNic(): string
    {
        return $this->systemNic->address();
    }
}
