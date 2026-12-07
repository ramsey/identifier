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
use Ramsey\Identifier\Exception\NotComparable;
use Ramsey\Identifier\Uuid\MicrosoftGuid;
use Ramsey\Identifier\Uuid\UntypedUuid;
use Ramsey\Identifier\Uuid\UuidV4;
use Ramsey\Identifier\Uuid\UuidV7;

use function usort;

/**
 * Measures the comparison of a UUID with another value, for each pair of forms
 * the two objects store their values in and for each kind of other value
 */
#[OutputTimeUnit('microseconds', precision: 3)]
#[Revs(20000)]
#[Warmup(2000)]
final class UuidComparisonBench
{
    private const int LIST_SIZE = 1000;

    private UuidV4 $uuid;
    private UuidV4 $equal;
    private UuidV4 $greater;
    private UntypedUuid $untyped;
    private UuidV7 $v7;
    private MicrosoftGuid $guid;

    /**
     * @var list<UuidV4>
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
        $this->uuid = new UuidV4(self::inForm(Fixtures::UUID_V4, $params['form']));
        $this->equal = new UuidV4(self::inForm(Fixtures::UUID_V4, $params['otherForm']));
        $this->greater = new UuidV4(self::inForm(Fixtures::UUID_V4_GREATER, $params['otherForm']));
    }

    public function setUpOtherKinds(): void
    {
        $this->uuid = new UuidV4(Fixtures::UUID_V4);
        $this->untyped = new UntypedUuid(Fixtures::UUID_V4);
        $this->v7 = new UuidV7(Fixtures::UUID_V7);
        $this->guid = new MicrosoftGuid(Fixtures::GUID);
    }

    /**
     * @param array{form: 'bytes' | 'string'} $params
     */
    public function setUpList(array $params): void
    {
        foreach (Fixtures::listOfUuidStrings(self::LIST_SIZE) as $string) {
            $this->list[] = new UuidV4(self::inForm($string, $params['form']));
        }
    }

    #[BeforeMethods('setUpPair')]
    #[ParamProviders(['provideStoredForms', 'provideOtherStoredForms'])]
    public function benchEqualsAnEqualValue(): void
    {
        $this->uuid->equals($this->equal);
    }

    #[BeforeMethods('setUpPair')]
    #[ParamProviders(['provideStoredForms', 'provideOtherStoredForms'])]
    public function benchEqualsAnotherValue(): void
    {
        $this->uuid->equals($this->greater);
    }

    #[BeforeMethods('setUpPair')]
    #[ParamProviders(['provideStoredForms', 'provideOtherStoredForms'])]
    public function benchCompareTo(): void
    {
        $this->uuid->compareTo($this->greater);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAnUntypedUuid(): void
    {
        $this->uuid->equals($this->untyped);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAnUntypedUuid(): void
    {
        $this->uuid->compareTo($this->untyped);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAnotherVersion(): void
    {
        $this->uuid->equals($this->v7);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAnotherVersion(): void
    {
        $this->uuid->compareTo($this->v7);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAMicrosoftGuid(): void
    {
        $this->uuid->equals($this->guid);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAMicrosoftGuid(): void
    {
        $this->uuid->compareTo($this->guid);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAString(): void
    {
        $this->uuid->equals(Fixtures::UUID_V4);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAString(): void
    {
        $this->uuid->compareTo(Fixtures::UUID_V4_GREATER);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchEqualsAValueThatCannotBeCompared(): void
    {
        $this->uuid->equals(Fixtures::INTEGER_SMALL);
    }

    #[BeforeMethods('setUpOtherKinds')]
    public function benchCompareToAValueThatCannotBeCompared(): void
    {
        try {
            $this->uuid->compareTo(Fixtures::INTEGER_SMALL);
        } catch (NotComparable) {
        }
    }

    #[BeforeMethods('setUpList')]
    #[ParamProviders('provideStringAndBytes')]
    #[Revs(20)]
    #[Warmup(2)]
    public function benchSort1000(): void
    {
        $list = $this->list;

        usort($list, static fn (UuidV4 $a, UuidV4 $b): int => $a->compareTo($b));
    }

    /**
     * @param 'bytes' | 'hexadecimal' | 'string' $form
     *
     * @return non-empty-string
     */
    private static function inForm(string $uuid, string $form): string
    {
        /** @var non-empty-string */
        return match ($form) {
            'string' => $uuid,
            'hexadecimal' => Fixtures::hexadecimal($uuid),
            'bytes' => Fixtures::bytes($uuid),
        };
    }
}
