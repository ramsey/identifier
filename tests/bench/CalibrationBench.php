<?php

declare(strict_types=1);

namespace Ramsey\Bench\Identifier;

use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;

/**
 * Measures a subject that does nothing, which is about the cost of one
 * revolution
 *
 * PHPBench passes a subject's parameters to it on every revolution, so a
 * subject that has parameters costs slightly more than this one.
 */
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(20000)]
#[Warmup(2000)]
final class CalibrationBench
{
    public function benchNothing(): void
    {
    }
}
