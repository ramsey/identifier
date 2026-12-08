<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Identifier\Uuid;
use ReflectionClass;

use function json_encode;
use function serialize;
use function unserialize;

/**
 * Adds the cases for the forms that every UUID keeps once it has converted
 * them
 *
 * A class that uses this trait also uses {@see UuidComparisonTests}, which
 * requires the comparisonSubjects() method these cases read: the same value
 * made from a string, from a hexadecimal string, and from bytes.
 */
trait UuidKeptFormsTests
{
    #[TestWith(['toBytes'])]
    #[TestWith(['toHexadecimal'])]
    #[TestWith(['toString'])]
    public function testKeepsAFormOnceItIsConverted(string $method): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $other = clone $uuid;

            $this->assertEquals($other, $uuid, $name);

            $converted = $uuid->{$method}();

            // An object that keeps a form is no longer loosely equal to one
            // that has not converted it yet. The two still have the same value.
            $this->assertNotEquals($other, $uuid, $name);
            $this->assertTrue($uuid->equals($other), $name);
            $this->assertSame(0, $uuid->compareTo($other), $name);
            $this->assertSame($converted, $uuid->{$method}(), $name);
            $this->assertSame($converted, $other->{$method}(), $name);
        }
    }

    public function testConvertingToAStringKeepsNoOtherForm(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $other = clone $uuid;

            $string = $uuid->toString();
            $other->toHexadecimal();

            // The second object has kept its hexadecimal form and no string,
            // and the first its string and no hexadecimal form.
            $this->assertNotEquals($other, $uuid, $name);
            $this->assertSame($string, $other->toString(), $name);
            $this->assertNotEquals($other, $uuid, $name);

            $uuid->toHexadecimal();

            $this->assertEquals($other, $uuid, $name);
        }
    }

    public function testEveryFormIsTheSameWhateverFormTheValueWasMadeFrom(): void
    {
        $subjects = static::comparisonSubjects();
        $first = $subjects['from a string'];

        foreach ($subjects as $name => $uuid) {
            // Convert in an order that differs from the order of the first
            // object, so no form depends on which one was converted before it.
            $this->assertSame($first->toInteger(), $uuid->toInteger(), $name);
            $this->assertSame($first->getSortKey(), $uuid->getSortKey(), $name);
            $this->assertSame($first->toBytes(), $uuid->toBytes(), $name);
            $this->assertSame($first->toString(), $uuid->toString(), $name);
            $this->assertSame($first->toHexadecimal(), $uuid->toHexadecimal(), $name);
            $this->assertSame($first->toUrn(), $uuid->toUrn(), $name);
            $this->assertSame((string) $first, (string) $uuid, $name);
            $this->assertSame(json_encode($first), json_encode($uuid), $name);
        }
    }

    public function testSerializeIsTheSameAfterEveryFormIsConverted(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $fresh = clone $uuid;
            $serialized = serialize($uuid);

            $string = $uuid->toString();
            $hexadecimal = $uuid->toHexadecimal();
            $bytes = $uuid->toBytes();
            $uuid->getSortKey();
            $uuid->toInteger();
            $uuid->toUrn();
            json_encode($uuid);

            $this->assertSame($string, (string) $uuid, $name);
            $this->assertSame($serialized, serialize($uuid), $name);

            $unserialized = unserialize($serialized);

            $this->assertInstanceOf(Uuid::class, $unserialized, $name);
            $this->assertEquals($fresh, $unserialized, $name);
            $this->assertSame($string, $unserialized->toString(), $name);
            $this->assertSame($hexadecimal, $unserialized->toHexadecimal(), $name);
            $this->assertSame($bytes, $unserialized->toBytes(), $name);
        }
    }

    public function testClassIsNotReadonly(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $this->assertFalse((new ReflectionClass($uuid))->isReadOnly(), $name);
        }
    }
}
