<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Ulid\Ulid;
use Ramsey\Test\Identifier\ComparisonTests;

use function strtoupper;

/**
 * Adds the comparison cases that every UUID shares
 */
trait UuidComparisonTests
{
    use ComparisonTests;

    #[TestWith(['from a string'])]
    #[TestWith(['from a hexadecimal string'])]
    public function testComparisonOfTwoValuesInTheSameTextFormConvertsNothing(string $subject): void
    {
        $uuid = static::comparisonSubjects()[$subject];
        $other = clone $uuid;
        $unused = clone $uuid;

        $this->assertTrue($uuid->equals($other));
        $this->assertSame(0, $uuid->compareTo($other));
        $this->assertEquals($unused, $uuid);
        $this->assertEquals($unused, $other);
    }

    #[TestWith(['from a string'])]
    #[TestWith(['from a hexadecimal string'])]
    public function testComparisonOfTwoValuesInTheSameTextFormIgnoresTheCaseOfLetters(string $subject): void
    {
        $uuid = static::comparisonSubjects()[$subject];
        $text = $subject === 'from a string' ? $uuid->toString() : $uuid->toHexadecimal();
        $other = new ($uuid::class)(strtoupper($text));

        $this->assertTrue($uuid->equals($other));
        $this->assertTrue($other->equals($uuid));
        $this->assertSame(0, $uuid->compareTo($other));
        $this->assertSame(0, $other->compareTo($uuid));
    }

    /**
     * @return array<string, Ulid>
     */
    protected static function sameSortKeyOfAnotherKind(): array
    {
        $values = [];

        foreach (static::comparisonSubjects() as $subject) {
            $values['a Ulid with the same bytes'] = new Ulid($subject->getSortKey());
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    protected static function notComparableValuesOfKind(): array
    {
        $values = ['a string of 16 digits' => '1234567890123456'];

        foreach (static::comparisonSubjects() as $subject) {
            $values['its bytes'] = $subject->toBytes();
            $values['its hexadecimal form'] = $subject->toHexadecimal();
            $values['its string form followed by a newline'] = $subject->toString() . "\n";
            $values['its string form in braces'] = '{' . $subject->toString() . '}';
        }

        return $values;
    }
}
