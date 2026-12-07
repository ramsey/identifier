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
use Ramsey\Identifier\Exception\NotComparable;
use Ramsey\Identifier\Ulid\MaxUlid;
use Ramsey\Identifier\Ulid\Ulid;
use Ramsey\Identifier\Uuid\UuidV7;

use function usort;

/**
 * Measures the comparison of a ULID with another value, for each pair of forms
 * the two objects store their values in and for each kind of other value
 */
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(5000)]
#[Warmup(500)]
final class UlidComparisonBench
{
    private const int LIST_SIZE = 1000;

    private Ulid $ulid;
    private Ulid $equal;
    private Ulid $greater;
    private MaxUlid $max;
    private UuidV7 $uuid;

    /**
     * @var list<Ulid>
     */
    private array $list = [];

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
     * @return Generator<string, array{otherForm: 'bytes' | 'hexadecimal' | 'string'}>
     */
    public function provideOtherStoredForms(): Generator
    {
        yield 'other stored as a string' => ['otherForm' => 'string'];
        yield 'other stored as hexadecimal' => ['otherForm' => 'hexadecimal'];
        yield 'other stored as bytes' => ['otherForm' => 'bytes'];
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
     *     form: 'bytes' | 'hexadecimal' | 'string',
     *     otherForm: 'bytes' | 'hexadecimal' | 'string',
     * } $params
     */
    public function setUpPair(array $params): void
    {
        $this->ulid = self::inForm(Fixtures::ULID, $params['form']);
        $this->equal = self::inForm(Fixtures::ULID, $params['otherForm']);
        $this->greater = self::inForm(Fixtures::ULID_GREATER, $params['otherForm']);
    }

    public function setUpOtherKinds(): void
    {
        $this->ulid = new Ulid(Fixtures::ULID);
        $this->max = new MaxUlid();
        $this->uuid = new UuidV7(Fixtures::UUID_V7);
    }

    /**
     * @param array{form: 'bytes' | 'string'} $params
     */
    public function setUpList(array $params): void
    {
        foreach (Fixtures::listOfBytes(self::LIST_SIZE) as $bytes) {
            $ulid = new Ulid($bytes);
            $this->list[] = $params['form'] === 'bytes' ? $ulid : new Ulid($ulid->toString());
        }
    }

    #[BeforeMethods('setUpPair')]
    #[ParamProviders(['provideStoredForms', 'provideOtherStoredForms'])]
    public function benchEqualsAnEqualValue(): void
    {
        $this->ulid->equals($this->equal);
    }

    #[BeforeMethods('setUpPair')]
    #[ParamProviders(['provideStoredForms', 'provideOtherStoredForms'])]
    public function benchEqualsAnotherValue(): void
    {
        $this->ulid->equals($this->greater);
    }

    #[BeforeMethods('setUpPair')]
    #[ParamProviders(['provideStoredForms', 'provideOtherStoredForms'])]
    public function benchCompareTo(): void
    {
        $this->ulid->compareTo($this->greater);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsTheMaxUlid(): void
    {
        $this->ulid->equals($this->max);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToTheMaxUlid(): void
    {
        $this->ulid->compareTo($this->max);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAUuid(): void
    {
        $this->ulid->equals($this->uuid);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAUuid(): void
    {
        $this->ulid->compareTo($this->uuid);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAString(): void
    {
        $this->ulid->equals(Fixtures::ULID);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAString(): void
    {
        $this->ulid->compareTo(Fixtures::ULID_GREATER);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAValueThatCannotBeCompared(): void
    {
        $this->ulid->equals(Fixtures::INTEGER_SMALL);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAValueThatCannotBeCompared(): void
    {
        try {
            $this->ulid->compareTo(Fixtures::INTEGER_SMALL);
        } catch (NotComparable) {
        }
    }

    #[BeforeMethods('setUpList')]
    #[ParamProviders('provideStringAndBytes')]
    #[Revs(2)]
    #[Warmup(1)]
    public function benchSort1000(): void
    {
        $list = $this->list;

        usort($list, static fn (Ulid $a, Ulid $b): int => $a->compareTo($b));
    }

    /**
     * @param non-empty-string $ulid
     * @param 'bytes' | 'hexadecimal' | 'string' $form
     */
    private static function inForm(string $ulid, string $form): Ulid
    {
        $inString = new Ulid($ulid);

        return match ($form) {
            'string' => $inString,
            'hexadecimal' => new Ulid($inString->toHexadecimal()),
            'bytes' => new Ulid($inString->toBytes()),
        };
    }
}
