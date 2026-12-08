<?php

declare(strict_types=1);

namespace Ramsey\Test\Identifier\Uuid;

use Ramsey\Identifier\NodeBasedUuid;

use function serialize;
use function strtolower;
use function strtoupper;

/**
 * Adds the cases for the node that a node-based UUID keeps once it has read it
 *
 * A class that uses this trait also uses {@see UuidComparisonTests}, which
 * requires the comparisonSubjects() method these cases read.
 */
trait UuidKeptNodeTests
{
    public function testKeepsTheNodeOnceItIsRead(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $this->assertInstanceOf(NodeBasedUuid::class, $uuid, $name);

            $other = clone $uuid;
            $unused = clone $uuid;
            $serialized = serialize($uuid);

            $node = $uuid->getNode();

            // Reading the node keeps the node and converts no other form.
            $this->assertNotEquals($other, $uuid, $name);
            $this->assertSame($node, $uuid->getNode(), $name);
            $this->assertSame($node, $other->getNode(), $name);
            $this->assertEquals($other, $uuid, $name);
            $this->assertSame($serialized, serialize($uuid), $name);
            $this->assertTrue($uuid->equals($unused), $name);

            // An object that has also converted its hexadecimal form differs,
            // so reading the node did not convert that form.
            $unused->getNode();
            $this->assertEquals($unused, $uuid, $name);
            $unused->toHexadecimal();
            $this->assertNotEquals($unused, $uuid, $name);
            $this->assertSame(strtolower($node), $node, $name);
        }
    }

    public function testReadsTheNodeFromAKeptForm(): void
    {
        foreach (static::comparisonSubjects() as $name => $uuid) {
            $this->assertInstanceOf(NodeBasedUuid::class, $uuid, $name);

            $fromString = clone $uuid;
            $fromString->toString();

            $fromHexadecimal = clone $uuid;
            $fromHexadecimal->toHexadecimal();

            $this->assertSame($uuid->getNode(), $fromString->getNode(), $name);
            $this->assertSame($uuid->getNode(), $fromHexadecimal->getNode(), $name);
        }
    }

    public function testNodeIsInLowercaseWhenTheValueIsInUppercase(): void
    {
        $subjects = static::comparisonSubjects();
        $node = $subjects['from bytes']->getNode();

        $string = new ($subjects['from a string']::class)(strtoupper($subjects['from a string']->toString()));
        $hexadecimal = new ($string::class)(strtoupper($string->toHexadecimal()));

        $this->assertInstanceOf(NodeBasedUuid::class, $string);
        $this->assertInstanceOf(NodeBasedUuid::class, $hexadecimal);
        $this->assertSame($node, $string->getNode());
        $this->assertSame($node, $hexadecimal->getNode());
    }
}
